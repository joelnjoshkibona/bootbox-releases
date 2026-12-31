<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** in-app (bell) notice to the delegator: the delegate accepted, declined or ended it. */
class DelegationAnsweredMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $to = $data['to'] ?? __('Your delegate');
        $with = ['user' => $to, 'starts' => $data['starts'], 'ends' => $data['ends']];
        [$subject, $body] = match ($data['answer'] ?? '') {
            'accepted' => [':user accepted your delegation', ':user accepted standing in for you from :starts to :ends.'],
            'declined' => [':user declined your delegation', ':user declined standing in for you from :starts to :ends.'],
            'ended' => [':user ended your delegation', ':user ended standing in for you from :starts to :ends.'],
            default => [':user answered your delegation', ':user answered standing in for you from :starts to :ends.'],
        };

        return ['subject' => __($subject, $with), 'body' => __($body, $with)];
    }
}
