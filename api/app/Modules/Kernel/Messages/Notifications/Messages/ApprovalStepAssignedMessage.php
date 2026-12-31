<?php

namespace App\Modules\Kernel\Messages\Notifications\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/**
 * In-app (bell) message for the approval.step_assigned action. Approval requests themselves are now told through
 * ApprovalNotifier (per-workflow channels and events, notification_deliveries rows), which sends pre-rendered
 * messages; this mapping stays for anything that still dispatches the action.
 */
class ApprovalStepAssignedMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $number = $data['number'] ?? __('A request');
        $step = $data['step_no'] ?? null;

        return [
            'subject' => __('Approval needed: :request', ['request' => $number]),
            'body' => __($step ? ':request is waiting for your decision at step :step. Open it under Requests to approve or reject it.' : ':request is waiting for your decision. Open it under Requests to approve or reject it.', ['request' => $number, 'step' => $step]),
        ];
    }
}
