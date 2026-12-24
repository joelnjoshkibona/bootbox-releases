<?php

namespace App\Platform\Actions;

use App\Platform\Modules\ModuleRegistry;

/** The operations the enabled modules declare ("operations" in module.json, see RecordOperation). */
final class ModuleOperations
{
    /** @return array<string, array{label: string, icon?: string, effect: string, class: class-string<RecordOperation>, approval?: mixed}> by key */
    public static function of(string $module): array
    {
        return ModuleRegistry::enabled()[$module]['manifest']['operations'] ?? [];
    }

    public static function make(string $module, string $key): RecordOperation
    {
        $class = self::of($module)[$key]['class'] ?? null;
        if ($class === null || ! is_subclass_of($class, RecordOperation::class)) {
            throw new \LogicException("{$module}.{$key}: its class must exist and implement ".RecordOperation::class);
        }

        return app($class);
    }
}
