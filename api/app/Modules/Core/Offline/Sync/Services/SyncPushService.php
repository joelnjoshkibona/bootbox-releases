<?php

namespace App\Modules\Core\Offline\Sync\Services;

use App\Modules\Core\Offline\Sync\SyncKeysModel;
use App\Modules\Core\Offline\Sync\SyncRecord;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\ModuleSaves;
use App\Platform\Forms\FormContext;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /sync/push: the phone's queued changes, in order. Each is applied once (its key is remembered for 30
 * days, so a resend gets the same answer and changes nothing), checked against the user's permissions at the
 * record's location, refused on a version that is not the server's (a conflict, with the server's copy), and applied
 * through the module's own Create, Edit or Delete service (an action through its own service), so the server's rules decide. Answers one result per change:
 * done (with the record as stored), conflict (with the server's record) or refused (with why). A create made in a
 * form opened with settings carries them (`context`: lock, hide), checked as the module's create checks them: a fixed
 * field the user may not see, or one the record changed, refuses it.
 */
class SyncPushService
{
    public const MAX = 200;

    private const NEEDS_APPROVAL = 'This needs approval: do it with signal, to send it for approval.';

    public function __construct(private SyncModules $modules) {}

    public function execute(array $data): array
    {
        $valid = validator($data, [
            'changes' => ['required', 'array', 'max:'.self::MAX],
            'changes.*.key' => ['required', 'string', 'max:64'],
            'changes.*.module' => ['required', 'string', 'max:80'],
            'changes.*.op' => ['required', 'in:create,edit,delete,action,attach'],
            'changes.*.name' => ['required_if:changes.*.op,action', 'required_if:changes.*.op,attach', 'nullable', 'string', 'max:80'],
            'changes.*.file' => ['required_if:changes.*.op,attach', 'nullable', 'array'],
            'changes.*.file.name' => ['required_with:changes.*.file', 'string', 'max:255'],
            'changes.*.file.data' => ['required_with:changes.*.file', 'string'],
            'changes.*.input' => ['nullable', 'array'],
            'changes.*.id' => ['required', 'string', 'max:64'],
            'changes.*.record' => ['nullable', 'array'],
            'changes.*.context' => ['nullable', 'array'],
            'changes.*.version' => ['nullable', 'integer', 'min:0'],
        ])->validate();

        /** @var UsersModel $user */
        $user = Auth::user();
        $results = [];
        foreach ($valid['changes'] as $change) {
            $results[] = $this->one($user, $change);
        }

        return ['status' => true, 'code' => 200, 'message' => __('Changes received'), 'data' => ['results' => $results]];
    }

    private function one(UsersModel $user, array $change): array
    {
        $seen = SyncKeysModel::query()->where('user_id', $user->id)->where('key', $change['key'])->value('result');
        if ($seen !== null) {
            return is_array($seen) ? $seen : json_decode((string) $seen, true);
        }

        $result = ['key' => $change['key']] + $this->apply($user, $change);
        SyncKeysModel::query()->create(['user_id' => $user->id, 'key' => $change['key'], 'result' => $result, 'created_at' => now()]);

        return $result;
    }

    private function apply(UsersModel $user, array $change): array
    {
        $module = $this->modules->get($change['module']);
        if (! $module) {
            return ['status' => 'refused', 'reason' => "{$change['module']} does not sync."];
        }
        $key = $module['key'];
        /** @var class-string<Model> $modelClass */
        $modelClass = $module['model'];
        $existing = $modelClass::query()->withTrashed()->where('uuid', $change['id'])->first();
        $record = array_diff_key((array) ($change['record'] ?? []), array_flip(['id', 'uuid', 'version', 'organization_id', 'created_at', 'updated_at', 'deleted_at', 'created_by_id', 'updated_by_id']));
        $record = SyncRecord::fromPhone($modelClass, $record); // links to records made on the phone; no claimed totals

        if ($change['op'] === 'create' && $existing) {
            return ['status' => 'done', 'record' => SyncRecord::toPhone($existing)]; // it arrived before (a resend after a lost answer)
        }
        if ($change['op'] !== 'create') {
            if (! $existing || $existing->deleted_at) {
                return ['status' => 'refused', 'reason' => __('This record was deleted on the server.')];
            }
            if ($change['op'] === 'attach') {
                return $this->attach($user, $module, $existing, (string) $change['name'], (array) $change['file']);
            }
            if ((int) ($change['version'] ?? 0) !== (int) $existing->version) {
                return ['status' => 'conflict', 'record' => SyncRecord::toPhone($existing)];
            }
        }

        if ($change['op'] === 'action') {
            return $this->action($user, $key, $modelClass, $existing, (string) $change['name'], (array) ($change['input'] ?? []));
        }

        if ($change['op'] === 'create' && is_array($change['context'] ?? null)) {
            $resolved = (new FormContext($key, (array) ($module['form_context'] ?? [])))->resolve($change['context']);
            $errors = $resolved['refused'] !== null
                ? [$resolved['refused']['field'] => $resolved['refused']['message']]
                : FormContext::changed($record, $resolved['fixed']);
            if ($errors !== []) {
                return ['status' => 'refused', 'reason' => implode(' ', $errors), 'errors' => array_map(fn ($m) => [$m], $errors)];
            }
            foreach ($resolved['fixed'] as $field => $fixed) {
                $record[$field] ??= $fixed['value'];
            }
        }

        $action = ['create' => 'create', 'edit' => 'edit', 'delete' => 'delete'][$change['op']];
        $locationId = $record['location_id'] ?? $existing?->location_id ?? null;
        if (! $this->can($user, "{$key}.{$action}", $locationId ? (int) $locationId : null)) {
            return ['status' => 'refused', 'reason' => __(match ($action) {
                'create' => 'You may not create this record (:permission).',
                'edit' => 'You may not edit this record (:permission).',
                default => 'You may not delete this record (:permission).',
            }, ['permission' => "{$key}.{$action}"])];
        }

        try {
            $answer = DB::transaction(fn () => app($module[$action])->execute($change['op'] === 'delete' ? [] : $record, ['uuid' => $change['id']]));
        } catch (ValidationException $e) {
            return ['status' => 'refused', 'reason' => collect($e->errors())->flatten()->implode(' '), 'errors' => $e->errors()];
        }
        if (($answer['data']['approval'] ?? false) === true) {
            return ['status' => 'refused', 'reason' => __(self::NEEDS_APPROVAL)];
        }
        if (! ($answer['status'] ?? false)) {
            return ['status' => 'refused', 'reason' => (string) ($answer['message'] ?? __('Refused.')), 'errors' => $answer['data'] ?? null];
        }
        $stored = $change['op'] === 'delete' ? null : SyncRecord::toPhone($modelClass::query()->where('uuid', $change['id'])->first());

        return ['status' => 'done', 'record' => $stored];
    }

    /**
     * a file the phone kept for a record's media column, sent after the record: into the Media library,
     * then the column set through the module's own Edit service (its permission at the record's location, its rules).
     * Not version-checked: it adds the file the phone took and merges nothing, and the phone cannot know the version its
     * own create was given.
     */
    private function attach(UsersModel $user, array $module, Model $existing, string $column, array $file): array
    {
        $key = $module['key'];
        if (! array_key_exists($column, defined($existing::class.'::MEDIA') ? $existing::MEDIA : [])) {
            return ['status' => 'refused', 'reason' => "{$key} has no file column {$column}."];
        }
        if (! $this->can($user, "{$key}.edit", $existing->location_id ? (int) $existing->location_id : null)) {
            return ['status' => 'refused', 'reason' => __('You may not edit this record (:permission).', ['permission' => "{$key}.edit"])];
        }
        if (ActionGate::holds($key, ModuleSaves::EDIT, $existing)) { // before the file is stored
            return ['status' => 'refused', 'reason' => __(self::NEEDS_APPROVAL)];
        }
        $bytes = base64_decode((string) $file['data'], true);
        if ($bytes === false || $bytes === '') {
            return ['status' => 'refused', 'reason' => __('The file could not be read.')];
        }
        $path = tempnam(sys_get_temp_dir(), 'attach');
        file_put_contents($path, $bytes);
        try {
            $upload = new UploadedFile($path, basename((string) $file['name']), null, null, true);
            $answer = DB::transaction(function () use ($module, $existing, $column, $upload, $user) {
                $media = app(MediaService::class)->getMediaById(app(MediaService::class)->createFile($upload, $user->id));

                return app($module['edit'])->execute([$column => $media?->uuid], ['uuid' => $existing->uuid]);
            });
        } catch (ValidationException $e) {
            return ['status' => 'refused', 'reason' => collect($e->errors())->flatten()->implode(' '), 'errors' => $e->errors()];
        } catch (\Exception $e) {
            return ['status' => 'refused', 'reason' => $e->getMessage()];
        } finally {
            @unlink($path);
        }
        if (! ($answer['status'] ?? false)) {
            return ['status' => 'refused', 'reason' => (string) ($answer['message'] ?? __('Refused.')), 'errors' => $answer['data'] ?? null];
        }

        return ['status' => 'done', 'record' => SyncRecord::toPhone($existing->fresh())];
    }

    /**
     * an action made on the phone without signal, run as the website's call runs it: the action's own service,
     * its permission at the record's location, the record's scope; one that waits for approval is not taken offline.
     */
    private function action(UsersModel $user, string $key, string $modelClass, Model $existing, string $name, array $input): array
    {
        $entry = ModuleActions::of($key)[$name] ?? null;
        if ($entry === null) {
            return ['status' => 'refused', 'reason' => "{$key} has no action {$name}."];
        }
        if (! $this->can($user, "{$key}.{$name}", $existing->location_id ? (int) $existing->location_id : null)) {
            return ['status' => 'refused', 'reason' => __('You may not do this (:permission).', ['permission' => "{$key}.{$name}"])];
        }
        try {
            $record = ModuleActions::find($key, $existing->uuid);
        } catch (ModelNotFoundException) {
            return ['status' => 'refused', 'reason' => __('This record is not one you can reach.')];
        }
        if (ActionGate::holds($key, $name, $record)) {
            return ['status' => 'refused', 'reason' => __(self::NEEDS_APPROVAL)];
        }
        if (isset($entry['reverses'])) {
            // an undo is checked against the server's records as they are now: never taken offline
            return ['status' => 'refused', 'reason' => __('Undoing needs the server: do it with signal.')];
        }
        try {
            $fresh = ModuleActions::run($key, $name, $record, SyncRecord::resolveLinks($modelClass, $input));
        } catch (ValidationException $e) {
            return ['status' => 'refused', 'reason' => collect($e->errors())->flatten()->implode(' '), 'errors' => $e->errors()];
        } catch (ApplicationException $e) {
            return ['status' => 'refused', 'reason' => $e->getMessage()];
        }

        return ['status' => 'done', 'record' => SyncRecord::toPhone($fresh)];
    }

    private function can(UsersModel $user, string $permission, ?int $locationId): bool
    {
        return EffectivePermissionService::instance()->allows($user, $permission, $locationId, CurrentOrganization::instance()->id());
    }
}
