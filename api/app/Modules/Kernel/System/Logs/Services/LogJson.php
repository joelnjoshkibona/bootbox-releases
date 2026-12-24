<?php

namespace App\Modules\Kernel\System\Logs\Services;

/**
 * The logs keep headers, payloads and bodies as JSON text. The details return them as JSON (an object stays an object, an
 * empty one is `{}`); text that is not JSON (an HTML error page, say) comes back as the string it is.
 */
class LogJson
{
    public static function decode(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value === [] ? (object) [] : $value;
        }

        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return $value === '' ? null : $value;
        }

        return $decoded === [] ? (object) [] : $decoded;
    }
}
