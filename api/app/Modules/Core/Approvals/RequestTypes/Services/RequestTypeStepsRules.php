<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use Illuminate\Validation\ValidationException;

/**
 * Shared by RequestTypesCreateService and RequestTypesEditService for the inline
 * request_type_steps rows -- each dimension is an optional set of ids (see
 * 13-request-types/module.md's Decisions), so validation can't just require a single field.
 */
class RequestTypeStepsRules
{
    public const LINE_RULES = [
        'request_type_steps' => ['array'],
        'request_type_steps.*' => ['array'],
        'request_type_steps.*.uuid' => ['nullable', 'string'],
        'request_type_steps.*.step_no' => ['required', 'integer', 'min:1'],
        'request_type_steps.*.name' => ['nullable', 'string', 'max:120'],
        'request_type_steps.*.approver_role_ids' => ['nullable', 'array'],
        'request_type_steps.*.approver_role_ids.*' => ['integer', 'exists_in_org:roles,id'],
        'request_type_steps.*.approver_permission_ids' => ['nullable', 'array'],
        'request_type_steps.*.approver_permission_ids.*' => ['integer', 'exists:permissions,id'],
        'request_type_steps.*.approver_user_ids' => ['nullable', 'array'],
        'request_type_steps.*.approver_user_ids.*' => ['integer', 'exists:users,id'],
        'request_type_steps.*.approver_combinator' => ['nullable', 'string', 'in:or,and'],
        'request_type_steps.*.required_approvals' => ['required', 'integer', 'min:1'],
    ];

    public const LINE_FIELDS = [
        'uuid', 'step_no', 'name', 'approver_role_ids', 'approver_permission_ids',
        'approver_user_ids', 'approver_combinator', 'required_approvals',
    ];

    /**
     * A step with every dimension empty could never be approved by anyone. Checked after
     * Laravel's own validate() so the field-shape errors above surface first.
     */
    public static function assertEveryStepHasAnApprover(array $steps): void
    {
        foreach ($steps as $index => $step) {
            $hasApprover = ! empty($step['approver_role_ids'])
                || ! empty($step['approver_permission_ids'])
                || ! empty($step['approver_user_ids']);

            if (! $hasApprover) {
                throw ValidationException::withMessages([
                    "request_type_steps.{$index}.approver_user_ids" => [__('Every step needs at least one role, permission, or user who can approve it.')],
                ]);
            }
        }
    }

    public static function normalizeCombinator(array $step): string
    {
        return $step['approver_combinator'] ?? RequestTypeStepsModel::COMBINATOR_OR;
    }
}
