<?php

namespace App\Platform\Actions;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Deleting a record, as an action that can wait for approval. Every enabled module with a delete route (one guarded by
 * {Module}.delete) and a {Module}DeleteService has it, with nothing to declare. In module.json, `"delete": {…}` may say
 * more: `"approval": false` with `"approval_why"` rules it out, `"approval": "on"` starts it on, `"label"` and `"effect"`
 * replace the words.
 */
final class ModuleDeletes
{
    public const KEY = 'delete';

    /** @return list<string> the modules whose delete can wait for approval */
    public static function modules(): array
    {
        return once(function () {
            $routed = [];
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (in_array('DELETE', $route->methods(), true)) {
                    foreach ($route->middleware() as $middleware) {
                        if (is_string($middleware) && str_starts_with($middleware, 'permission:') && str_ends_with($middleware, '.delete')) {
                            $routed[substr($middleware, 11, -7)] = true;
                        }
                    }
                }
            }
            $platform = MainRoles::platformOnlyModules();

            return array_values(array_filter(array_keys(ModuleRegistry::enabled()), fn (string $key) => isset($routed[$key])
                && ! in_array($key, $platform, true)
                && self::entry($key)['approval'] !== false
                && class_exists(self::serviceClass($key))
                && class_exists(ModuleActions::model($key))));
        });
    }

    /** @return array{label: string, effect: string, approval: mixed} */
    public static function entry(string $module): array
    {
        return ((array) (ModuleRegistry::enabled()[$module]['manifest']['delete'] ?? [])) + [
            'label' => 'Delete '.self::noun($module),
            'effect' => 'The '.Str::after(self::noun($module), ' ').' is deleted.',
            'approval' => null,
        ];
    }

    /** One of the module's records in words: "a location", "an announcement". */
    public static function noun(string $module): string
    {
        $noun = Str::lower(Str::singular(Str::headline($module)));

        return (preg_match('/^[aeiou]/', $noun) && ! str_starts_with($noun, 'us') ? 'an ' : 'a ').$noun;
    }

    /** The module a delete service (or a product's own version of it) deletes for, or null. */
    public static function moduleOf(object $service): ?string
    {
        for ($class = $service::class; $class !== false; $class = get_parent_class($class)) {
            $module = Str::beforeLast(class_basename($class), 'DeleteService');
            if (str_ends_with($class, 'DeleteService') && isset(ModuleRegistry::enabled()[$module]) && self::serviceClass($module) === $class) {
                return in_array($module, self::modules(), true) ? $module : null;
            }
        }

        return null;
    }

    /**
     * Why the record cannot be deleted now, or null: the check the Delete dialog shows. Asking for a delete that is
     * blocked is refused with it, and it is looked at again when the request is approved.
     */
    public static function refusal(string $module, Model $record): ?string
    {
        $check = Str::replaceLast('DeleteService', 'DeleteCheckService', self::serviceClass($module));
        if (! class_exists($check)) {
            return null;
        }
        $answer = app($check)->execute(['uuid' => $record->getAttribute('uuid')]);
        if (($answer['status'] ?? false) !== true) {
            return ($answer['code'] ?? null) === 404 ? __('It is not a record the user who approves can reach.') : (string) ($answer['message'] ?? __('The delete check failed.'));
        }
        if (($answer['data']['can_delete'] ?? true) !== false) {
            return null;
        }
        $reasons = array_filter(array_column($answer['data']['relationships'] ?? [], 'message'));

        return $reasons === [] ? __('Other records still need it.') : implode(' ', $reasons);
    }

    /** Deletes the record through its module's own service; the reason when the service refuses, else null. */
    public static function run(string $module, Model $record): ?string
    {
        $answer = ActionGate::within(fn () => app(self::serviceClass($module))->execute([], ['uuid' => $record->getAttribute('uuid')]));

        return is_array($answer) && ($answer['status'] ?? true) === false ? (string) ($answer['message'] ?? __('It could not be deleted.')) : null;
    }

    private static function serviceClass(string $module): string
    {
        return ModuleRegistry::enabled()[$module]['namespace']."\\Services\\{$module}DeleteService";
    }
}
