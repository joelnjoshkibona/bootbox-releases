<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalActions;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalNotifier;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRoster;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRouting;
use App\Modules\Core\Approvals\Requests\Engine\ModuleDeleteApproval;
use App\Modules\Core\Approvals\Requests\Engine\ModuleOperationApproval;
use App\Modules\Core\Approvals\Requests\Engine\ModuleSaveApproval;
use App\Modules\Core\Approvals\Requests\Engine\RequestPresenter;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuration › Approval workflows: the workflow rows, the editor's save with the capacity rule
 * (a step that can't be met blocks Save and switching on), the action and approver options and the live preview.
 */
class RequestTypesWorkflowService
{
    public function list(array $data): array
    {
        $data['params'] = (array) ($data['params'] ?? []);
        $data['params']['sort'] ??= 'name';
        $data['params']['order'] ??= 'asc';
        $roster = $this->roster();

        return app(RequestTypesListService::class)->execute($data, false, 'csv', RequestTypesModel::query(), function (array $rows) use ($roster) {
            $types = RequestTypesModel::query()->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');

            return array_map(fn ($row) => $this->row($types[$row['id']], $roster), $rows);
        });
    }

    public function view(string $uuid): array
    {
        return Helpers::success($this->row($this->find($uuid), $this->roster()), 'Record fetched successfully');
    }

    public function create(array $data): array
    {
        return $this->save(null, $data);
    }

    public function edit(string $uuid, array $data): array
    {
        return $this->save($this->find($uuid), $data);
    }

    /** POST /request-types/{uuid}/active {active}: switching on needs every step to be met. */
    public function setActive(string $uuid, array $data): array
    {
        $valid = validator($data, ['active' => ['required', 'boolean']])->validate();
        $type = $this->find($uuid);
        $roster = $this->roster();
        if ($valid['active'] && ! $this->canBeMet($type, $roster)) {
            throw ValidationException::withMessages(['active' => [__('Fix the workflow first')]]);
        }
        $type->update(['status_id' => $valid['active'] ? StatusesModel::ACTIVE : StatusesModel::INACTIVE, 'updated_by_id' => Auth::id()]);

        return Helpers::success($this->row($type->fresh(), $roster), $valid['active'] ? 'Workflow on' : 'Workflow off');
    }

    /** Every action that can wait for approval, by module, with the organization's workflow for it (null: never switched on). */
    public function actions(): array
    {
        $roster = $this->roster();
        $types = RequestTypesModel::query()->get()->keyBy('code');
        $actions = ApprovalActions::all(); // read once: it goes through every module
        $out = [];
        foreach (RequestTypesCatalog::types() as $code => [$name, $icon, $effect]) {
            $module = Str::before($code, '.');
            $action = isset($actions[$code]) ? ApprovalActions::make($actions[$code]) : null;
            $kind = match (true) {
                $action instanceof ModuleDeleteApproval => 'delete',
                $action instanceof ModuleSaveApproval => $action->creates() ? 'create' : 'edit',
                default => 'action',
            };
            $out[] = [
                'code' => $code,
                'module' => $module,
                'module_title' => Str::headline($module),
                // create, edit and delete are named the same for every module; an action by its own label
                'kind' => $kind,
                // who may do it while it does not wait
                'permission' => $action instanceof ModuleOperationApproval ? $action->operation()->permissions()[0] : $code,
                'label' => $name,
                'icon' => $icon,
                'effect' => $effect,
                'workflow' => $types->has($code) ? $this->row($types[$code], $roster) : null,
            ];
        }
        $order = array_flip(['create', 'edit', 'action', 'delete']);
        usort($out, fn ($a, $b) => [$a['module_title'], $order[$a['kind']], $a['label']] <=> [$b['module_title'], $order[$b['kind']], $b['label']]);

        return Helpers::success($out, 'Records fetched successfully');
    }

    /** POST /request-types/actions/{code}/active {active}: the first time it is switched on, its workflow is made. */
    public function setActionActive(string $code, array $data): array
    {
        $valid = validator($data, ['active' => ['required', 'boolean']])->validate();
        abort_unless(isset(RequestTypesCatalog::types()[$code]), 404, __('Record not found'));
        $type = RequestTypesModel::query()->where('code', $code)->first();
        if ($type === null) {
            abort_unless((bool) $valid['active'], 404, __('Record not found'));

            return Helpers::success($this->row(RequestTypesCatalog::make($code)->fresh(), $this->roster()), 'Workflow on');
        }

        return $this->setActive((string) $type->uuid, $data);
    }

    /** The editor's "Who can approve" options, grouped as in the prototype. */
    public function approverOptions(): array
    {
        $organizationId = (int) CurrentOrganization::instance()->id();
        $roster = $this->roster();
        $custom = RolesModel::query()->where('organization_id', $organizationId)->where('role_type', '!=', 'system')
            ->where('status_id', StatusesModel::ACTIVE)->orderBy('name')->get(['uuid', 'name'])
            ->map(fn ($r) => ['kind' => 'role', 'id' => $r->uuid, 'label' => $r->name])->values()->all();
        $main = array_map(fn ($key) => ApprovalRouting::mainChip($key), array_values(array_intersect(array_merge([RolesModel::OWNER, RolesModel::ADMIN, RolesModel::EDITOR], MainRoles::productKeys()), MainRoles::offered())));
        // The permissions of the gated actions: an approver "with Tasks.close" is someone who may do it themselves.
        $gated = array_keys(array_filter(ApprovalActions::all(), fn ($action) => ! $action instanceof ModuleOperationApproval)); // an operation is no permission of its own
        $perms = array_map(fn ($name) => ['kind' => 'perm', 'id' => $name, 'label' => __('Anyone with :permission', ['permission' => $name])], $gated);
        $approvers = array_map(fn ($m) => ['kind' => 'user', 'id' => $m->uuid, 'label' => $m->name], $roster->active());

        return Helpers::success([
            ['group' => 'Custom roles (at the location or above)', 'options' => $custom],
            ['group' => 'Main roles', 'options' => array_map(fn ($c) => ['kind' => $c['kind'], 'id' => $c['id'], 'label' => $c['label']], $main)],
            ['group' => 'Permission', 'options' => $perms],
            ['group' => 'User', 'options' => $approvers],
        ], 'Records fetched successfully');
    }

    /** POST /request-types/preview {steps, location_uuid}: who each step would go to, and its capacity, live. */
    public function preview(array $data): array
    {
        validator($data, [
            'steps' => ['present', 'array'],
            'steps.*.approvers' => ['nullable', 'array'],
            'steps.*.combinator' => ['nullable', 'in:or,and'],
            'steps.*.required' => ['nullable', 'integer', 'min:1'],
            'location_uuid' => ['nullable', 'string'],
        ])->validate();
        $organizationId = (int) CurrentOrganization::instance()->id();
        $roster = $this->roster();
        $locationId = ! empty($data['location_uuid'])
            ? DB::table('locations')->where('uuid', $data['location_uuid'])->where('organization_id', $organizationId)->value('id')
            : null;

        $steps = [];
        foreach (array_values((array) $data['steps']) as $i => $step) {
            $chips = $this->chipsFromInput((array) ($step['approvers'] ?? []), $organizationId, $roster, "steps.{$i}.approvers", true);
            $combinator = ($step['combinator'] ?? 'or') === 'and' ? 'and' : 'or';
            $required = max(1, (int) ($step['required'] ?? 1));
            $route = ApprovalRouting::resolve($chips, $combinator, $required, $roster, $locationId ? (int) $locationId : null, null);
            $steps[] = [
                'users' => array_map(fn ($p) => ['uuid' => $p['uuid'], 'name' => $p['name'], 'why' => $p['why']], $route['users']),
                'escalated' => $route['escalated'],
                'short' => $route['short'],
                'capacity' => ApprovalRouting::capacity($chips, $combinator, $required, $roster),
            ];
        }

        return Helpers::success(['steps' => $steps], 'Preview');
    }

    /** The row the list, the view and every save answer. */
    public function row(RequestTypesModel $type, ApprovalRoster $roster): array
    {
        $steps = ApprovalEngine::steps((int) $type->id)->map(function (RequestTypeStepsModel $step) use ($roster) {
            $chips = ApprovalRouting::approversOf($step, $roster);
            $combinator = (string) ($step->approver_combinator ?: 'or');
            $required = max(1, (int) $step->required_approvals);

            return [
                'uuid' => $step->uuid,
                'name' => RequestPresenter::stepName($step),
                'approvers' => array_map(fn ($c) => ['kind' => $c['kind'], 'id' => $c['id'], 'label' => $c['label']], $chips),
                'combinator' => $combinator,
                'required' => $required,
                'notify' => $step->notify_channels === null && ! $step->notify_required ? null
                    : ['channels' => ApprovalNotifier::channelsFor($step->requestType ?? new RequestTypesModel, $step), 'required' => (bool) $step->notify_required],
                'capacity' => ApprovalRouting::capacity($chips, $combinator, $required, $roster),
            ];
        })->values()->all();

        $settings = ApprovalNotifier::settingsOf($type);

        return [
            'uuid' => $type->uuid,
            'name' => $type->name,
            'code' => $type->code,
            'icon' => RequestPresenter::iconOf($type),
            'description' => $type->description,
            'active' => (string) $type->status_id === StatusesModel::ACTIVE,
            'scope' => $type->scope ?: RequestTypesModel::SCOPE_ALL,
            'open_count' => RequestsModel::query()->where('request_type_id', $type->id)->whereIn('status', ApprovalEngine::OPEN)->count(),
            'can_be_met' => $steps !== [] && collect($steps)->every(fn ($s) => $s['capacity']['ok']),
            'notify' => $settings,
            'steps' => $steps,
        ];
    }

    public function canBeMet(RequestTypesModel $type, ApprovalRoster $roster): bool
    {
        return (bool) $this->row($type, $roster)['can_be_met'];
    }

    private function save(?RequestTypesModel $type, array $data): array
    {
        $organizationId = (int) CurrentOrganization::instance()->id();
        $roster = $this->roster();
        $valid = validator($data, [
            'name' => ['required', 'string', 'max:255', Rule::unique('request_types', 'name')->where('organization_id', $organizationId)->ignore($type?->id)],
            'code' => ['required', 'string', 'max:50', Rule::unique('request_types', 'code')->where('organization_id', $organizationId)->ignore($type?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'scope' => ['nullable', 'in:all,location'],
            'active' => ['nullable', 'boolean'],
            'notify' => ['nullable', 'array'],
            'notify.channels' => ['nullable', 'array'],
            'notify.channels.*' => ['string', Rule::in(ApprovalNotifier::CHANNELS)],
            'notify.events' => ['nullable', 'array'],
            'notify.events.*' => ['boolean'],
            'notify.remind_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'notify.remind_max' => ['nullable', 'integer', 'min:0', 'max:20'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.uuid' => ['nullable', 'string'],
            'steps.*.name' => ['required', 'string', 'max:120'],
            'steps.*.approvers' => ['required', 'array', 'min:1'],
            'steps.*.approvers.*.kind' => ['required', 'in:main,role,perm,user'],
            'steps.*.approvers.*.id' => ['required', 'string'],
            'steps.*.combinator' => ['nullable', 'in:or,and'],
            'steps.*.required' => ['required', 'integer', 'min:1', 'max:20'],
            'steps.*.notify' => ['nullable', 'array'],
            'steps.*.notify.channels' => ['nullable', 'array'],
            'steps.*.notify.channels.*' => ['string', Rule::in(ApprovalNotifier::CHANNELS)],
            'steps.*.notify.required' => ['nullable', 'boolean'],
        ], [
            'steps.required' => __('Add at least one step.'),
            'steps.*.name.required' => __('Name the step.'),
            'steps.*.approvers.required' => __('Add who can approve.'),
            'steps.*.approvers.min' => __('Add who can approve.'),
        ])->validate();

        // every step must be possible to meet.
        $steps = [];
        $errors = [];
        foreach (array_values($valid['steps']) as $i => $step) {
            $stored = ApprovalRouting::storeApprovers($step['approvers'], $organizationId, "steps.{$i}.approvers");
            $chips = ApprovalRouting::approversOf($stored, $roster);
            $combinator = ($step['combinator'] ?? 'or') === 'and' ? 'and' : 'or';
            $capacity = ApprovalRouting::capacity($chips, $combinator, (int) $step['required'], $roster);
            if (! $capacity['ok']) {
                $errors["steps.{$i}.required"] = [$this->capacityMessage($capacity, (int) $step['required'])];
            }
            $steps[] = $stored + [
                'uuid' => $step['uuid'] ?? null,
                'name' => trim($step['name']),
                'approver_combinator' => $combinator,
                'required_approvals' => (int) $step['required'],
                'notify_channels' => isset($step['notify']['channels']) ? array_values(array_intersect(ApprovalNotifier::CHANNELS, $step['notify']['channels'])) : null,
                'notify_required' => (bool) ($step['notify']['required'] ?? false),
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $defaults = ApprovalNotifier::defaults();
        $notify = [
            'channels' => array_values(array_intersect(ApprovalNotifier::CHANNELS, $valid['notify']['channels'] ?? $defaults['channels'])),
            'events' => array_merge($defaults['events'], array_map('boolval', array_intersect_key($valid['notify']['events'] ?? [], $defaults['events']))),
            'remind_hours' => (int) ($valid['notify']['remind_hours'] ?? $defaults['remind_hours']),
            'remind_max' => (int) ($valid['notify']['remind_max'] ?? $defaults['remind_max']),
        ];

        $saved = DB::transaction(function () use ($type, $valid, $steps, $notify) {
            $attributes = [
                'name' => trim($valid['name']),
                'code' => trim($valid['code']),
                'description' => $valid['description'] ?? null,
                'scope' => $valid['scope'] ?? RequestTypesModel::SCOPE_ALL,
                'notify_settings' => $notify,
                'status_id' => ($valid['active'] ?? true) ? StatusesModel::ACTIVE : StatusesModel::INACTIVE,
                'requires_approval' => true,
            ];
            if ($type) {
                $type->update($attributes + ['updated_by_id' => Auth::id()]);
            } else {
                $type = RequestTypesModel::query()->create($attributes + ['created_by_id' => Auth::id()]);
            }

            // Steps are matched by uuid; their numbers follow the order sent. Removed steps are deleted.
            $existing = RequestTypeStepsModel::query()->where('request_type_id', $type->id)->get()->keyBy('uuid');
            $kept = [];
            // Renumber out of the way first, so the new order never collides with the old one mid-save.
            RequestTypeStepsModel::query()->where('request_type_id', $type->id)->update(['step_no' => DB::raw('step_no + 1000')]);
            foreach ($steps as $i => $step) {
                $uuid = $step['uuid'];
                unset($step['uuid']);
                $row = $uuid ? $existing->get($uuid) : null;
                $attributes = $step + ['step_no' => $i + 1];
                if ($row) {
                    $row->update($attributes + ['updated_by_id' => Auth::id()]);
                } else {
                    $row = RequestTypeStepsModel::query()->create($attributes + ['request_type_id' => $type->id, 'created_by_id' => Auth::id()]);
                }
                $kept[] = $row->id;
            }
            RequestTypeStepsModel::query()->where('request_type_id', $type->id)->whereNotIn('id', $kept)->delete();

            return $type;
        });

        return Helpers::success($this->row($saved->fresh(), $roster), $type ? 'Workflow saved' : 'Workflow created', $type ? 200 : 201);
    }

    public function capacityMessage(array $capacity, int $required): string
    {
        $one = $capacity['n'] === 1;

        return __($required > 1
            ? ($one ? ':count user can approve this step; it needs at least :min (:required approvals + 1, because the requester can’t approve their own request). Add approvers or lower the count.'
                : ':count users can approve this step; it needs at least :min (:required approvals + 1, because the requester can’t approve their own request). Add approvers or lower the count.')
            : ($one ? ':count user can approve this step; it needs at least :min. Add approvers or lower the count.'
                : ':count users can approve this step; it needs at least :min. Add approvers or lower the count.'),
            ['count' => $capacity['n'], 'min' => $capacity['min'], 'required' => $required]);
    }

    /** @return array chips from client {kind, id} pairs; unknown ones are dropped when $lenient */
    private function chipsFromInput(array $approvers, int $organizationId, ApprovalRoster $roster, string $field, bool $lenient): array
    {
        try {
            return ApprovalRouting::approversOf(ApprovalRouting::storeApprovers($approvers, $organizationId, $field), $roster);
        } catch (ValidationException $e) {
            if (! $lenient) {
                throw $e;
            }
            $kept = array_values(array_filter($approvers, function ($a) use ($organizationId, $field) {
                try {
                    ApprovalRouting::storeApprovers([$a], $organizationId, $field);

                    return true;
                } catch (ValidationException) {
                    return false;
                }
            }));

            return ApprovalRouting::approversOf(ApprovalRouting::storeApprovers($kept, $organizationId, $field), $roster);
        }
    }

    private function find(string $uuid): RequestTypesModel
    {
        return RequestTypesModel::query()->where('uuid', $uuid)->first() ?? abort(404, __('Record not found'));
    }

    private function roster(): ApprovalRoster
    {
        $organizationId = CurrentOrganization::instance()->id() ?? throw new ApplicationException(__('Choose an organization first.'));

        return ApprovalRoster::for((int) $organizationId);
    }
}
