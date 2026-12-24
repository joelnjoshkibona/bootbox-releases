<?php

namespace App\Modules\Custom\Work\Scenarios\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** The sign-in code as a chat message. */
class SignInCodeMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        return ['subject' => null, 'body' => "Your sign-in code is {$data['code']}. It works for 5 minutes."];
    }
}
