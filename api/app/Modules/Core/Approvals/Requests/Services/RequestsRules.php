<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;

/**
 * A request's workflow fields (`number`, `status`, `current_step`, `requester_id`,
 * `subject_type`/`subject_id`) are owned by ApprovalService::submit() / RequestsActService,
 * never by a plain field edit -- both HEADER_RULES below exclude them, and assertDraft() blocks
 * Edit/Delete once submit() has moved a request past `draft` (every request created through the
 * normal Submit flow leaves `draft` immediately, so this is schema-ready for a future
 * manual-draft-save feature rather than a path real requests take today).
 */
class RequestsRules
{
    public static function headerRules(): array
    {
        return [
            'request_type_id' => ['required', 'integer', 'exists_in_org:request_types,id'],
            'location_id' => ['nullable', 'integer', 'exists_in_org:locations,id', ...(class_exists('App\Platform\Rules\AccessibleLocation') ? [new AccessibleLocation] : [])],
            'amount' => ['nullable', 'numeric'],
            'reason' => ['nullable', 'string'],
        ];
    }

    public const LINE_RULES = [
        'request_items' => ['array'],
        'request_items.*' => ['array'],
        'request_items.*.uuid' => ['nullable', 'string'],
        'request_items.*.item_id' => ['nullable', 'integer', 'exists:items,id'],
        'request_items.*.description' => ['nullable', 'string'],
        'request_items.*.quantity' => ['nullable', 'numeric'],
        'request_items.*.amount' => ['nullable', 'numeric'],
    ];

    public static function assertDraft(RequestsModel $model, string $message = 'This request has already been submitted.'): void
    {
        if ($model->status !== RequestsModel::STATUS_DRAFT) {
            throw new ApplicationException(__($message));
        }
    }
}
