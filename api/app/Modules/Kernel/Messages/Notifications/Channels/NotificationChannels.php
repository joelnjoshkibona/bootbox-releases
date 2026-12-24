<?php

namespace App\Modules\Kernel\Messages\Notifications\Channels;

use App\Modules\Kernel\Messages\Notifications\Enums\NotificationChannel;

/** The channels a notification may go through: the platform's (NotificationChannel) and the ones products tag (ChannelSender). */
class NotificationChannels
{
    public const TAG = 'notification-channels';

    /** @return list<string> every channel's key */
    public static function keys(): array
    {
        return array_values(array_unique([...NotificationChannel::values(), ...array_keys(self::senders())]));
    }

    /** The product's sender for this channel, or null for one of the platform's (or an unknown one). */
    public static function sender(string $key): ?ChannelSender
    {
        return self::senders()[$key] ?? null;
    }

    /** @return array<string, ChannelSender> */
    private static function senders(): array
    {
        $out = [];
        foreach (app()->tagged(self::TAG) as $sender) {
            if (! $sender instanceof ChannelSender) {
                throw new \LogicException(get_class($sender).' is tagged '.self::TAG.' but does not implement '.ChannelSender::class.'.');
            }
            if (in_array($sender->key(), NotificationChannel::values(), true)) {
                throw new \LogicException("The channel {$sender->key()} is the platform's own: a product's channel needs a key of its own.");
            }
            $out[$sender->key()] = $sender;
        }

        return $out;
    }
}
