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
        $number = $data['number'] ?? 'A request';
        $step = $data['step_no'] ?? null;

        return [
            'subject' => "Approval needed: {$number}",
            'body' => "{$number} is waiting for your decision".($step ? " at step {$step}" : '').'. Open it under Requests to approve or reject it.',
        ];
    }
}
