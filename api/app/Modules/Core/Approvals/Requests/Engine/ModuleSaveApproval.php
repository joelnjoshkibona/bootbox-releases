<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\ModuleSaves;
use App\Platform\Actions\PendingSave;
use App\Platform\Actions\SaveChanges;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;

/**
 * Approval for creating or changing a module's record. The request comes from the save itself (ActionGate::holdsSave), with
 * the checked values, and for a change the version it was made on. Once approved the module's own service saves them as
 * the user who asked, by its rules as they are then; a record that changed meanwhile is left as it is.
 */
final class ModuleSaveApproval extends ModuleActionApproval
{
    protected function entry(): array
    {
        return ModuleSaves::entry($this->module, $this->key) + ['icon' => $this->creates() ? 'CirclePlus' : 'Pencil'];
    }

    public function creates(): bool
    {
        return $this->key === ModuleSaves::CREATE;
    }

    /** What a request keeps of the save. */
    public function metaOf(PendingSave $save): array
    {
        return [
            'label' => $this->label($save->record),
            'service' => class_basename($save->service),
            'input' => $save->input,
            'params' => $save->params,
            'changes' => $save->changes,
            'base' => $save->creates() ? null : self::baseOf($save->record, array_keys($save->input)),
        ];
    }

    public function meta(Model $subject, array $input): array
    {
        throw new ApplicationException(__('Send the form itself: its save asks for the approval.'));
    }

    public function onRequestApproved(RequestsModel $request, ?Model $subject): void
    {
        // a new record is not there yet: what is missing then is not a reason
        parent::onRequestApproved($request, $this->creates() ? $this->draft($request) : $subject);
    }

    protected function apply(RequestsModel $request, Model $subject): ?string
    {
        $meta = (array) $request->subject_meta;
        if (! $this->creates() && self::baseOf($subject, array_keys((array) $meta['input'])) != $meta['base']) {
            $by = UsersModel::query()->whereKey($subject->getAttribute('updated_by_id'))->value('name');

            return ($by ? "{$by} changed" : 'Somebody changed').' the record after this was asked. Nothing newer is overwritten: ask again from the record as it is now.';
        }
        $user = $this->requester($request, [$this->permission()], $this->locationId($subject));
        if (is_string($user)) {
            return $user;
        }
        $answer = self::as($user, fn () => $this->service((string) $meta['service'])->execute((array) $meta['input'], (array) $meta['params']));
        if (! ($answer['status'] ?? false)) {
            return (string) ($answer['message'] ?? __('It could not be saved.'));
        }
        if ($this->creates()) { // the request links to what it made
            $made = $answer['data'] ?? null;
            $uuid = $made instanceof Model ? $made->getAttribute('uuid') : ($made['uuid'] ?? null);
            $record = $uuid ? ModuleActions::model($this->module)::query()->where('uuid', $uuid)->first() : null;
            if ($record) {
                $request->update(['subject_type' => $record::class, 'subject_id' => (string) $record->getKey(), 'subject_meta' => ['id' => $record->getAttribute('uuid')] + $meta]);
            }
        }

        return null;
    }

    /** The unsaved record a create's request describes. */
    private function draft(RequestsModel $request): Model
    {
        $meta = (array) $request->subject_meta;
        $model = ModuleActions::model($this->module);

        return (new $model)->forceFill(array_filter((array) $meta['input'] + (array) $meta['params'], 'is_scalar'));
    }

    /** The module's own service, by the name the request kept. */
    private function service(string $name): object
    {
        $class = substr(ModuleActions::model($this->module), 0, -strlen("{$this->module}Model"))."Services\\{$name}";
        if (! class_exists($class)) {
            throw new ApplicationException(__('It can no longer be saved: this version has another form for it.'));
        }

        return app($class);
    }

    /** The version a change is made on: the record's own number, else when it was last saved and the values being changed. */
    private static function baseOf(Model $record, array $fields): array
    {
        if (array_key_exists('version', $record->getAttributes())) {
            return ['version' => (int) $record->getAttribute('version')];
        }
        sort($fields);

        return ['updated_at' => (string) $record->getRawOriginal('updated_at'), 'values' => json_encode(array_map(fn ($f) => SaveChanges::current($record, $f), array_combine($fields, $fields)))];
    }
}
