<?php

namespace App\Modules\Kernel\System\Queue\Driver;

use Illuminate\Contracts\Encryption\Encrypter;

/**
 * The job object a queue payload carries (`data.command`), read the way Laravel's own worker reads it
 * (CallQueuedHandler::getCommand): a serialized object, or, for a job that implements ShouldBeEncrypted (an email that
 * carries a sign-in link, for one), that serialized object encrypted with the app key. Reading the encrypted form with
 * a bare unserialize() fails, and in a web request that warning is an exception: the job was never queued.
 * Null when the command is missing or can't be read.
 */
final class QueuedCommand
{
    public static function from(mixed $command): ?object
    {
        if (! is_string($command) || $command === '') {
            return null;
        }
        try {
            $serialized = str_starts_with($command, 'O:') ? $command : app(Encrypter::class)->decrypt($command);
            $object = is_string($serialized) ? unserialize($serialized) : null;

            return is_object($object) ? $object : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
