<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\ApprovalNeeded;
use App\Platform\Actions\PendingBatch;
use App\Platform\Actions\PendingSave;
use App\Platform\Actions\SaveChanges;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Model;

/** An action waits while the organization's workflow for it is on (ApprovalGateService). */
final class RequestsActionApprovals implements ActionApprovals
{
    public function needsApproval(string $module, string $key, Model $record): bool
    {
        $action = ApprovalActions::for("{$module}.{$key}");

        return $action !== null && app(ApprovalGateService::class)->needsApproval($action, $record);
    }

    public function save(PendingSave $save): array
    {
        /** @var ModuleSaveApproval|ModuleOperationApproval $action */
        $action = ApprovalActions::for("{$save->module}.{$save->key}");
        $gate = app(ApprovalGateService::class);
        $type = $gate->workflow($action, $save->record) ?? throw new \LogicException('No approval workflow applies to this save.');
        $open = $save->creates() ? null : $gate->openRequest($action, $save->record, $type, null);
        $asked = request()->input('_approval');
        if (is_array($asked) && $open === null) {
            $note = trim((string) ($asked['note'] ?? ''));
            $request = app(ApprovalService::class)->submit($save->creates() ? null : $save->record, (int) $type->id, [], null, $note === '' ? null : mb_substr($note, 0, 2000), $action->locationId($save->record), $action->metaOf($save) + [
                'type' => $save->module, 'id' => $save->creates() ? null : (string) $save->record->getAttribute('uuid'), 'kind' => $save->module,
            ]);

            return Helpers::success(['approval_request' => $gate->present($request)], 'Request sent', 202);
        }

        return Helpers::error(ApprovalNeeded::MESSAGE, 409, [
            'approval' => true,
            'action' => $action->permission(),
            'subject_type' => $save->module,
            'subject_id' => $save->creates() ? null : (string) $save->record->getAttribute('uuid'),
            'label' => $action->label($save->record),
            'open' => $open ? ['number' => $open->number, 'status' => $open->status] : null,
            'preview' => $gate->preview($action, $save->record, $type),
            'creates' => $save->creates(),
            'changes' => SaveChanges::present($save->changes),
        ]);
    }

    public function batch(PendingBatch $batch): array
    {
        return app(BatchRequests::class)->ask($batch);
    }

    public function waiting(): array
    {
        if (! CurrentOrganization::instance()->id() || app(ApprovalGateService::class)->actorIsOwner()) {
            return [];
        }
        $on = RequestTypesModel::query()->where('status_id', StatusesModel::ACTIVE)->where('requires_approval', true)->has('requestTypeSteps')->pluck('code')->all();

        return array_values(array_intersect(array_keys(ApprovalActions::all()), $on));
    }
}
