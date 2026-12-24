<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Platform\Modules\ModuleResolver;

/**
 * Trash-specific module resolver.
 * Delegates to the shared ModuleResolver and filters to only modules with SoftDeletes.
 */
class TrashModuleResolver
{
    /**
     * Get all modules that support trash (have SoftDeletes).
     */
    public static function getModules(): array
    {
        return ModuleResolver::getTrashableModules();
    }

    /**
     * Resolve a module name to its model class.
     * Returns null if not registered or doesn't use SoftDeletes.
     */
    public static function resolve(string $module): ?string
    {
        $modelClass = ModuleResolver::resolve($module);
        if (! $modelClass) {
            return null;
        }
        if (! ModuleResolver::usesSoftDeletes($modelClass)) {
            return null;
        }

        return $modelClass;
    }

    /**
     * Check if a model class uses SoftDeletes.
     */
    public static function usesSoftDeletes(string $modelClass): bool
    {
        return ModuleResolver::usesSoftDeletes($modelClass);
    }
}
