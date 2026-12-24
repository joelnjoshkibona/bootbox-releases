<?php

namespace App\Platform\Modules;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Resolves module names to model classes using the modules' own manifests (ModuleRegistry).
 * Used by SelectController, TrashController, and any feature that needs
 * dynamic module access.
 *
 * Security: only enabled modules (a module.json with enabled true) are accessible.
 */
class ModuleResolver
{
    protected static ?array $cachedRegistry = null;

    protected static array $modelCache = [];

    /**
     * Get all registered modules from the registry.
     * Cached for the duration of the request.
     */
    public static function getRegistry(): array
    {
        if (self::$cachedRegistry === null) {
            self::$cachedRegistry = ModuleRegistry::enabled();
        }

        return self::$cachedRegistry;
    }

    /**
     * Check if a module is registered.
     */
    public static function isRegistered(string $module): bool
    {
        $moduleName = Str::studly(str_replace('-', '_', $module));

        return array_key_exists($moduleName, self::getRegistry());
    }

    /**
     * Get all registered module names with labels.
     */
    public static function getModuleList(): array
    {
        return collect(self::getRegistry())->map(function ($config, $key) {
            return [
                'key' => $key,
                'label' => Str::headline($key),
                'type' => $config['type'] ?? 'System',
            ];
        })->values()->toArray();
    }

    /**
     * Resolve a module name to its Eloquent model class.
     * Returns null if module is not registered or model doesn't exist.
     */
    public static function resolve(string $module): ?string
    {
        $moduleName = Str::studly(str_replace('-', '_', $module));

        // Check cache first
        if (isset(self::$modelCache[$moduleName])) {
            return self::$modelCache[$moduleName];
        }

        // Must be in registry
        if (! self::isRegistered($moduleName)) {
            return null;
        }

        // Resolve using the namespace from the registry (handles module groups / sub-folders)
        $registry = self::getRegistry();
        $registryNamespace = $registry[$moduleName]['namespace'] ?? null;
        $modelClass = $registryNamespace ? "{$registryNamespace}\\{$moduleName}Model" : null;

        $resolved = ($modelClass && class_exists($modelClass)) ? $modelClass : null;

        // Cache the result
        self::$modelCache[$moduleName] = $resolved;

        return $resolved;
    }

    /**
     * Check if a model class uses SoftDeletes.
     */
    public static function usesSoftDeletes(string $modelClass): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($modelClass));
    }

    /**
     * Get all modules that have a model with SoftDeletes.
     */
    public static function getTrashableModules(): array
    {
        return collect(self::getRegistry())->filter(function ($config, $key) {
            $modelClass = self::resolve($key);

            return $modelClass && self::usesSoftDeletes($modelClass);
        })->map(function ($config, $key) {
            return [
                'key' => $key,
                'label' => Str::headline($key),
            ];
        })->values()->toArray();
    }
}
