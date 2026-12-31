<?php

namespace App\Modules\Kernel\System\Drafts;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Generic, module-agnostic draft persistence — not per-module-subclassed
 * like HasActivityHistory, since save/find/discard is identical regardless
 * of which module the draft belongs to (see the project's Drafts module
 * plan for the full design).
 */
class DraftsService
{
    /** Sliding expiry window, in days — recomputed on every save(). */
    public const TTL_DAYS = 14;

    /** Fixed record_key sentinel for a not-yet-saved (create) record. */
    public const NEW_RECORD_KEY = '__new__';

    public function save(array $data): array
    {
        $validData = validator($data, [
            'module' => ['required', 'string'],
            'module_group' => ['required', 'string'],
            'form_type' => ['required', 'in:create,edit'],
            'record_key' => ['nullable', 'string'],
            'title' => ['nullable', 'string', 'max:255'],
            'payload' => ['required', 'array'],
        ])->validate();

        $permissionCheck = $this->checkPermission($validData['module'], $validData['form_type']);
        if ($permissionCheck !== null) {
            return $permissionCheck;
        }

        // A caller-supplied record_key on a create-type draft disambiguates
        // separate create contexts for the same module (e.g. the module's
        // own standalone /create page vs. a "+ Add New" quick-create popup
        // nested inside a different form's picker field) -- without this,
        // every create draft for a module collapsed onto the same
        // NEW_RECORD_KEY row regardless of where it was opened from, so an
        // inline quick-create's autosave silently overwrote an unrelated
        // in-progress standalone-page draft, and vice versa. Falls back to
        // NEW_RECORD_KEY when the caller doesn't supply one, preserving the
        // original single-slot behavior for the primary create flow.
        $recordKey = $validData['record_key']
            ?? ($validData['form_type'] === 'create' ? self::NEW_RECORD_KEY : null);

        if (empty($recordKey)) {
            return Helpers::error('record_key is required for edit drafts.', 422);
        }

        $draft = DraftsModel::updateOrCreate(
            [
                'user_id' => Auth::id(),
                'module' => $validData['module'],
                'module_group' => $validData['module_group'],
                'form_type' => $validData['form_type'],
                'record_key' => $recordKey,
            ],
            [
                'payload' => $validData['payload'],
                'title' => $validData['title'] ?? null,
                'expires_at' => now()->addDays(self::TTL_DAYS),
            ]
        );

        // uuid is a DB-generated default (see the migration's
        // DB::raw(Helpers::getDefaultUuidByDriver())) — on the create path,
        // updateOrCreate()'s returned instance only has the attributes we
        // explicitly set, so uuid reads back null until reloaded from the DB.
        $draft->refresh();

        return Helpers::success(['uuid' => $draft->uuid], 'Draft saved');
    }

    public function find(array $params): array
    {
        $validData = validator($params, [
            'module' => ['required', 'string'],
            'module_group' => ['required', 'string'],
            'form_type' => ['required', 'in:create,edit'],
            'record_key' => ['nullable', 'string'],
        ])->validate();

        $permissionCheck = $this->checkPermission($validData['module'], $validData['form_type']);
        if ($permissionCheck !== null) {
            return $permissionCheck;
        }

        // A caller-supplied record_key on a create-type draft disambiguates
        // separate create contexts for the same module (e.g. the module's
        // own standalone /create page vs. a "+ Add New" quick-create popup
        // nested inside a different form's picker field) -- without this,
        // every create draft for a module collapsed onto the same
        // NEW_RECORD_KEY row regardless of where it was opened from, so an
        // inline quick-create's autosave silently overwrote an unrelated
        // in-progress standalone-page draft, and vice versa. Falls back to
        // NEW_RECORD_KEY when the caller doesn't supply one, preserving the
        // original single-slot behavior for the primary create flow.
        $recordKey = $validData['record_key']
            ?? ($validData['form_type'] === 'create' ? self::NEW_RECORD_KEY : null);

        if (empty($recordKey)) {
            return Helpers::success(null, 'No draft found');
        }

        $draft = DraftsModel::where('user_id', Auth::id())
            ->where('module', $validData['module'])
            ->where('module_group', $validData['module_group'])
            ->where('form_type', $validData['form_type'])
            ->where('record_key', $recordKey)
            ->where('expires_at', '>', now())
            ->first();

        return Helpers::success($draft ? [
            'uuid' => $draft->uuid,
            'title' => $draft->title,
            'payload' => $draft->payload,
            'updated_at' => $draft->updated_at,
        ] : null, $draft ? 'Draft found' : 'No draft found');
    }

    /**
     * List every non-expired draft the current user has for a given
     * create context (module + module_group) — supports multiple
     * simultaneous drafts per module, each under its own client-generated
     * `record_key` (a fresh uuid allocated per create session — see
     * useDraft.ts). Lets a form's own draft picker show "you have 3 drafts
     * for this — resume one, discard any, or start fresh" instead of the
     * single upsert-slot restore/discard banner `find()` backs.
     *
     * `edit` intentionally has no equivalent: an edit draft is already
     * uniquely keyed by the real record's own uuid, so there is never more
     * than one to choose from.
     *
     * Deliberately excludes `payload` — this is a lightweight list for a
     * picker UI (uuid/record_key/updated_at only); a caller resumes a
     * specific entry via the existing `find()` (passing that entry's
     * record_key) to fetch its full payload only when actually needed.
     */
    public function listForContext(array $params): array
    {
        $validData = validator($params, [
            'module' => ['required', 'string'],
            'module_group' => ['required', 'string'],
        ])->validate();

        $permissionCheck = $this->checkPermission($validData['module'], 'create');
        if ($permissionCheck !== null) {
            return $permissionCheck;
        }

        $drafts = DraftsModel::where('user_id', Auth::id())
            ->where('module', $validData['module'])
            ->where('module_group', $validData['module_group'])
            ->where('form_type', 'create')
            ->where('expires_at', '>', now())
            ->orderByDesc('updated_at')
            ->get(['uuid', 'record_key', 'title', 'updated_at']);

        return Helpers::success($drafts->map(fn (DraftsModel $draft) => [
            'uuid' => $draft->uuid,
            'record_key' => $draft->record_key,
            'title' => $draft->title,
            'updated_at' => $draft->updated_at,
        ])->values(), 'Drafts fetched');
    }

    /**
     * List non-expired drafts. Every user sees only their own — except the
     * single seeded developer account (UsersModel::DEVELOPER, id 2, the
     * account this codebase's own e2e/dev tooling already treats as the
     * full-permission account), who sees everyone's, annotated with the
     * owning user's name/username for context.
     *
     * The owner lookup is a separate cross-connection query, not an Eloquent
     * relation — DraftsModel lives on the logs connection, the users table
     * on the main one, same convention as ActivityLogsModel::getUser().
     */
    public function listMine(): array
    {
        $userId = Auth::id();
        $isDeveloper = (string) $userId === UsersModel::DEVELOPER;

        $query = DraftsModel::where('expires_at', '>', now())->orderByDesc('updated_at');
        if (! $isDeveloper) {
            $query->where('user_id', $userId);
        }
        $drafts = $query->get();

        $usersById = collect();
        if ($isDeveloper && $drafts->isNotEmpty()) {
            $usersById = DB::connection()
                ->table('users')
                ->whereIn('id', $drafts->pluck('user_id')->unique())
                ->get(['id', 'name', 'username'])
                ->keyBy('id');
        }

        $result = $drafts->map(function (DraftsModel $draft) use ($isDeveloper, $usersById) {
            $entry = [
                'uuid' => $draft->uuid,
                'module' => $draft->module,
                'module_group' => $draft->module_group,
                'form_type' => $draft->form_type,
                'record_key' => $draft->record_key,
                'title' => $draft->title,
                'updated_at' => $draft->updated_at,
                'expires_at' => $draft->expires_at,
            ];

            if ($isDeveloper) {
                $owner = $usersById->get($draft->user_id);
                $entry['owner'] = [
                    'id' => $draft->user_id,
                    'name' => $owner->name ?? null,
                    'username' => $owner->username ?? null,
                ];
            }

            return $entry;
        })->values();

        return Helpers::success([
            'drafts' => $result,
            'is_developer' => $isDeveloper,
        ], 'Drafts fetched');
    }

    public function discard(string $uuid): array
    {
        $deleted = DraftsModel::where('uuid', $uuid)
            ->where('user_id', Auth::id())
            ->delete();

        return Helpers::success(['deleted' => (bool) $deleted], $deleted ? 'Draft discarded' : 'Draft not found');
    }

    /**
     * Draft save/find requires the same permission the real create/edit
     * action would need — matches the naming convention every generated
     * module's own routes already use ({Module}.create / {Module}.edit),
     * via the same Gate the route-level 'permission' middleware checks
     * (see PermissionMiddleware / TrashController for the same call shape).
     *
     * Returns an error response array to short-circuit the caller on
     * denial, or null when the check passes.
     */
    private function checkPermission(string $module, string $formType): ?array
    {
        $permission = "{$module}.".($formType === 'edit' ? 'edit' : 'create');

        if (! Gate::allows('permission', [$permission])) {
            return Helpers::error(__('You do not have permission to draft changes for :module.', ['module' => $module]), 403);
        }

        return null;
    }
}
