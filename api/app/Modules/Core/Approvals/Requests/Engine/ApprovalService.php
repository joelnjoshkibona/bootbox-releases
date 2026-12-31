<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\DocumentNumberService;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * 14.01 Submit for Approval -- the hand-authored integration point the whole approvals layer
 * exists to provide. Not a generator seam.
 *
 * Callers are the modules' own services, gating a real action behind approval ($subject set), through
 * the approval gate (requests come only from actions; there is no standalone request form).
 */
class ApprovalService
{
    /**
     * @param  Model|null  $subject  Any Eloquent model registered as a morph target on Requests.
     *                               Null for a standalone request raised directly by a user.
     * @param  int|string  $requestType  A request_types.id or .code.
     * @param  array  $items  Each: item_id (nullable), description, quantity, amount.
     * @param  array|null  $subjectMeta  What the gated action is about: a label, a frozen snapshot, an export's format and filters.
     * @param  int|null  $requesterId  Who asks (default: the signed-in user); seeders pass it.
     */
    public function submit(
        ?Model $subject,
        int|string $requestType,
        array $items = [],
        ?float $amount = null,
        ?string $reason = null,
        ?int $locationId = null,
        ?array $subjectMeta = null,
        ?int $requesterId = null
    ): RequestsModel {
        $requesterId ??= Auth::id();
        $type = RequestTypesModel::query()
            ->when(
                is_int($requestType),
                fn ($q) => $q->where('id', $requestType),
                fn ($q) => $q->where('code', $requestType)
            )
            ->where('status_id', StatusesModel::ACTIVE)
            ->first();

        if (! $type) {
            throw new ApplicationException(__('Unknown or inactive request type.'));
        }

        if ($subject) {
            // The same subject may have open requests of different types (publish and export of one form); one per type.
            $alreadyPending = RequestsModel::where('subject_type', $subject::class)
                ->where('subject_id', (string) $subject->getKey())
                ->where('request_type_id', $type->id)
                ->whereIn('status', [
                    RequestsModel::STATUS_SUBMITTED,
                    RequestsModel::STATUS_IN_REVIEW,
                ])
                ->exists();

            if ($alreadyPending) {
                throw new ApplicationException(__('This already has a pending request.'));
            }
        }

        $request = RequestsModel::create([
            'number' => app(DocumentNumberService::class)->next('RQ', RequestsModel::TABLE),
            'request_type_id' => $type->id,
            'requester_id' => $requesterId,
            'location_id' => $locationId,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'subject_meta' => $subjectMeta,
            'amount' => $amount,
            'reason' => $reason,
            'status' => RequestsModel::STATUS_SUBMITTED,
            'current_step' => 0,
            'created_by_id' => $requesterId ?? UsersModel::SYSTEM,
        ]);

        foreach ($items as $item) {
            RequestItemsModel::create([
                'request_id' => $request->id,
                'item_id' => $item['item_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'amount' => $item['amount'] ?? null,
                'created_by_id' => $requesterId ?? UsersModel::SYSTEM,
            ]);
        }

        if (! $type->requires_approval) {
            $request->update(['status' => RequestsModel::STATUS_APPROVED]);
            ApprovalEngine::hook($request, 'onRequestApproved');
        } else {
            ApprovalEngine::start($request);
        }

        return $request->fresh();
    }
}
