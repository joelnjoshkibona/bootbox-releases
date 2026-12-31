<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** in-app (bell) notice to the delegate: they are asked to stand in. */
class DelegationRequestedMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $from = $data['from'] ?? __('Someone');
        $with = ['user' => $from, 'starts' => $data['starts'], 'ends' => $data['ends']];

        return [
            'subject' => __(':user asks you to stand in', $with),
            'body' => __(':user asks you to approve for them from :starts to :ends. Accept or decline it under Approvals › My delegations.', ['ends' => $data['ends'].(! empty($data['reason']) ? " ({$data['reason']})" : '')] + $with),
        ];
    }
}
