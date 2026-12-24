<?php

namespace App\Modules\Kernel\Messages\Notifications\Enums;

/**
 * NotificationChannel
 *
 * The delivery channel a notification mapping / notification record is sent through.
 * Replaces the old DB-driven TemplateChannels lookup — channels are now a fixed,
 * code-defined set rather than an admin-editable table.
 */
enum NotificationChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
    case Push = 'push';
    case Inapp = 'inapp';

    /**
     * Get all enum values as a flat array, e.g. for validation rules.
     *
     * @return string[]
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
