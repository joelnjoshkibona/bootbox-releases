<?php

namespace App\Platform\Http;

use App\Platform\Modules\ModuleRegistry;
use RuntimeException;

/** The ModuleSelect a module declares in its module.json ("select"), resolved from the container. */
class ModuleSelects
{
    /** The class a module declares, or null; a class that does not exist or is not a ModuleSelect fails loudly. */
    public static function classOf(string $moduleKey): ?string
    {
        $module = ModuleRegistry::get($moduleKey);
        $declared = $module['manifest']['select'] ?? null;
        if ($declared === null) {
            return null;
        }
        $class = str_contains((string) $declared, '\\') ? ltrim((string) $declared, '\\') : $module['namespace'].'\\'.$declared;
        if (! class_exists($class) || ! is_subclass_of($class, ModuleSelect::class)) {
            throw new RuntimeException("Module {$moduleKey} declares \"select\": \"{$declared}\", which must be a class implementing ".ModuleSelect::class);
        }

        return $class;
    }

    public static function for(string $moduleKey): ?ModuleSelect
    {
        $class = self::classOf($moduleKey);

        return $class === null ? null : app($class);
    }
}
