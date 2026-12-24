<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** in-app (bell) notice to the delegator: the delegate accepted, declined or ended it. */
class DelegationAnsweredMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $to = $data['to'] ?? 'Your delegate';
        $what = ['accepted' => 'accepted', 'declined' => 'declined', 'ended' => 'ended'][$data['answer'] ?? ''] ?? 'answered';

        return [
            'subject' => "{$to} {$what} your delegation",
            'body' => "{$to} {$what} standing in for you from {$data['starts']} to {$data['ends']}.",
        ];
    }
}
