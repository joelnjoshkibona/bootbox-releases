<?php

namespace App\Modules\Kernel\Messages\Notifications\Contracts;

/**
 * NotificationMessage
 *
 * Contract for non-email channel message builders (SMS / push / in-app).
 * The class named in notification_mappings.mailable_class for a
 * non-email channel must implement this interface. SendNotificationJob
 * instantiates it with no constructor arguments and calls build($data)
 * to obtain the rendered subject/body for that channel's dispatch driver.
 */
interface NotificationMessage
{
    /**
     * Build the message content for a given data payload.
     *
     * @return array{subject: ?string, body: string}
     */
    public function build(array $data): array;
}
