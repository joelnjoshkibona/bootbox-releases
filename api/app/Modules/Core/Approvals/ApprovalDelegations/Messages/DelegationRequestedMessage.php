<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** in-app (bell) notice to the delegate: they are asked to stand in. */
class DelegationRequestedMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $from = $data['from'] ?? 'Someone';

        return [
            'subject' => "{$from} asks you to stand in",
            'body' => "{$from} asks you to approve for them from {$data['starts']} to {$data['ends']}".(! empty($data['reason']) ? " ({$data['reason']})" : '').'. Accept or decline it under Approvals › My delegations.',
        ];
    }
}
