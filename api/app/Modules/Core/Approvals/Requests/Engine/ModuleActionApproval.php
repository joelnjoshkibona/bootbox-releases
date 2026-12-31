<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Actions\ActionJournal;
use App\Platform\Actions\ModuleActions;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Approval for a module's own action: the approval engine's ApprovalAction, made from the manifest entry, so an action
 * needs no class of its own to wait for approval. Once the last step approves, the action's own service runs on
 * the record with the fields the request was raised with.
 */
class ModuleActionApproval implements ApprovalAction
{
    use RunsAsRequester;

    public function __construct(protected readonly string $module, protected readonly string $key) {}

    protected function entry(): array
    {
        return ModuleActions::entry($this->module, $this->key);
    }

    public function permission(): string
    {
        return "{$this->module}.{$this->key}";
    }

    public function subjectType(): string
    {
        return $this->module;
    }

    public function name(): string
    {
        return (string) ($this->entry()['label'] ?? $this->key);
    }

    public function requestTypeCode(): string
    {
        return $this->permission();
    }

    public function icon(): string
    {
        return (string) ($this->entry()['icon'] ?? 'Stamp');
    }

    public function effect(): string
    {
        return (string) ($this->entry()['effect'] ?? '');
    }

    public function find(string $id): Model
    {
        return ModuleActions::find($this->module, $id);
    }

    public function authorize(Model $subject): void
    {
        abort_unless(Gate::allows('permission', [$this->permission()]), 403);
    }

    public function locationId(Model $subject): ?int
    {
        return $subject->getAttribute('location_id') !== null ? (int) $subject->getAttribute('location_id') : null;
    }

    public function locationName(Model $subject): ?string
    {
        $id = $this->locationId($subject);

        return $id ? LocationsModel::query()->whereKey($id)->value('name') : null;
    }

    public function label(Model $subject): string
    {
        $columns = array_filter([ModuleRegistry::enabled()[$this->module]['manifest']['label'] ?? null, 'name', 'title', 'label', 'number', 'code', 'file_name', 'uuid']);
        foreach ($columns as $column) {
            if (is_scalar($value = $subject->getAttribute($column)) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return '';
    }

    /** The fields are validated when the request is raised, and kept on it for when it is approved. */
    public function meta(Model $subject, array $input): array
    {
        // not sent for approval when it does not apply to the record in its status (the entry's "from")
        if (($why = ModuleActions::refusal($this->module, $this->key, $subject)) !== null) {
            throw new ApplicationException($why);
        }

        return ['label' => $this->label($subject), 'data' => ModuleActions::service($this->module, $this->key)->validate((array) ($input['data'] ?? []))];
    }

    /** One open request per record and action. */
    public function isDuplicate(array $openMeta, array $newMeta): bool
    {
        return true;
    }

    public function onRequestApproved(RequestsModel $request, ?Model $subject): void
    {
        try {
            $why = $subject === null ? __(ActionNotRun::GONE) : $this->apply($request, $subject);
        } catch (ValidationException $e) {
            $why = collect($e->errors())->flatten()->implode(' ');
        } catch (ApplicationException $e) {
            $why = $e->getMessage();
        } catch (ModelNotFoundException) {
            $why = __(ActionNotRun::GONE);
        }
        if ($why !== null) {
            throw new ActionNotRun($why);
        }
    }

    /** Does it, after checking again: the record may have moved on while the request waited. Why it was not done, or null. */
    protected function apply(RequestsModel $request, Model $subject): ?string
    {
        if (($why = ModuleActions::refusal($this->module, $this->key, $subject)) !== null) {
            return $why;
        }
        $service = ModuleActions::service($this->module, $this->key);
        $data = $service->validate((array) (($request->subject_meta ?? [])['data'] ?? []));
        ModuleActions::stamp($subject); // the approver's decision made the change
        // journaled like any run, with the approval that let it happen
        DB::transaction(fn () => ActionJournal::record($this->module, $this->key, $subject, fn () => $service->handle($subject, $data), (int) $request->id));

        return null;
    }

    public function onRequestRejected(RequestsModel $request, ?Model $subject): void {}
}
