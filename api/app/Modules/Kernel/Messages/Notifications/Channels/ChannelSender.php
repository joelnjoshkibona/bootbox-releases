<?php

namespace App\Modules\Kernel\Messages\Notifications\Channels;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;

/**
 * A delivery channel a product adds beside the platform's (email, sms, push, inapp): WhatsApp, a team chat. Bind it
 * in the product module's provider with $this->app->tag([WhatsAppChannel::class], NotificationChannels::TAG); its key
 * may then be a notification mapping's or subscription's channel, and every notification on it is sent through send().
 */
interface ChannelSender
{
    /** The channel's key, stored on mappings and notifications: "whatsapp". Not one of the platform's. */
    public function key(): string;

    /** Sends one notification: its recipient is $notification->recipient, its words are in $payload (subject, body_text, body_html, action_url). */
    public function send(NotificationsModel $notification, array $payload): DeliveryResult;
}
