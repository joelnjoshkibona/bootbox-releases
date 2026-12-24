<?php

namespace App\Modules\Custom\Work\Scenarios\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/** Told to whoever follows ID cards: one was printed. */
class IdCardPrintedMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        return ['subject' => 'ID card printed', 'body' => "{$data['name']}'s ID card ({$data['badge_number']}) was printed."];
    }
}
