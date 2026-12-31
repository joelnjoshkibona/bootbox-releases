<?php

namespace App\Platform\Actions;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Creating and changing a record, as actions that can wait for approval. Every enabled module with a route guarded by
 * {Module}.create (or .edit) and a {Module}CreateService (or EditService) has them, with nothing to declare. In
 * module.json, `"create": {…}` and `"edit": {…}` say more, as `"delete"` does: `"approval": false` with `"approval_why"`
 * rules one out, `"approval": "on"` starts it on, `"label"` and `"effect"` replace the words.
 */
final class ModuleSaves
{
    public const CREATE = 'create';

    public const EDIT = 'edit';

    public const KEYS = [self::CREATE => 'CreateService', self::EDIT => 'EditService'];

    /** @return list<string> the modules whose create (or edit) can wait for approval */
    public static function modules(string $key): array
    {
        return array_values(array_filter(self::routed($key), fn (string $module) => self::entry($module, $key)['approval'] !== false));
    }

    /** @return list<string> every module of an organization's own that has the route and the service, those ruled out too */
    public static function routed(string $key): array
    {
        return once(function () use ($key) {
            $routed = [];
            foreach (Route::getRoutes()->getRoutes() as $route) {
                foreach (in_array('GET', $route->methods(), true) ? [] : $route->middleware() as $middleware) {
                    if (is_string($middleware) && preg_match('/^permission:(\w+)\.'.$key.'$/', $middleware, $m)) {
                        $routed[$m[1]] = true;
                    }
                }
            }
            $platform = MainRoles::platformOnlyModules();

            return array_values(array_filter(array_keys(ModuleRegistry::enabled()), fn (string $module) => isset($routed[$module])
                && ! in_array($module, $platform, true)
                && class_exists(self::serviceClass($module, $key))
                && class_exists(ModuleActions::model($module))));
        });
    }

    /** @return array{label: string, effect: string, approval: mixed} */
    public static function entry(string $module, string $key): array
    {
        $noun = ModuleDeletes::noun($module);

        return ((array) (ModuleRegistry::enabled()[$module]['manifest'][$key] ?? [])) + ($key === self::CREATE
            ? ['label' => __('Create :noun', ['noun' => $noun]), 'effect' => __(':noun is created.', ['noun' => ucfirst($noun)]), 'approval' => null]
            : ['label' => __('Change :noun', ['noun' => $noun]), 'effect' => __('The change is saved.'), 'approval' => null]);
    }

    /** @return array{0: string, 1: string}|null [module, create|edit] a service (or a product's own version of it) saves for */
    public static function of(object $service): ?array
    {
        for ($class = $service::class; $class !== false; $class = get_parent_class($class)) {
            foreach (self::KEYS as $key => $suffix) {
                $module = str_ends_with($class, $suffix) ? Str::beforeLast(class_basename($class), $suffix) : '';
                if (isset(ModuleRegistry::enabled()[$module]) && self::serviceClass($module, $key) === $class) {
                    return in_array($module, self::modules($key), true) ? [$module, $key] : null;
                }
            }
        }

        return null;
    }

    private static function serviceClass(string $module, string $key): string
    {
        return ModuleRegistry::enabled()[$module]['namespace']."\\Services\\{$module}".self::KEYS[$key];
    }
}
