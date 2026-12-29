<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\ModuleDeletes;
use App\Platform\Actions\ModuleOperations;
use App\Platform\Actions\ModuleSaves;
use App\Platform\Modules\ModuleRegistry;

/**
 * The registry of approval-gated actions, keyed by permission name. A module declares its gated actions in its
 * module.json: "approval_actions": ["App\\Modules\\Custom\\Work\\Tasks\\Actions\\TasksCloseAction"]. Each class implements
 * ApprovalAction. A module's own actions, its delete, and creating and changing its records need no class and no mark: each can wait for approval, and an
 * organization's Owner switches it on. An entry with "approval": false (and "approval_why") is not listed; "on" (or true)
 * starts it on. Tests may register doubles at runtime; those win.
 */
class ApprovalActions
{
    private const OWN = 'App\\Modules\\Core\\Approvals\\';

    /** @var array<string, class-string<ApprovalAction>> actions registered at runtime (tests and test doubles); they win over the built-in ones */
    private static array $registered = [];

    /** @return array<string, class-string<ApprovalAction>|ApprovalAction> */
    public static function all(): array
    {
        return self::$registered + self::declared();
    }

    /** @return array<string, class-string<ApprovalAction>|ApprovalAction> every action of the enabled modules that can wait, keyed by permission */
    public static function declared(): array
    {
        $out = [];
        $deletes = ModuleDeletes::modules();
        $saves = array_map(ModuleSaves::modules(...), array_combine(array_keys(ModuleSaves::KEYS), array_keys(ModuleSaves::KEYS)));
        $never = MainRoles::platformOnlyModules();
        foreach (ModuleRegistry::enabled() as $key => $module) {
            // the platform's own tools, and approvals themselves: an organization could lock itself out
            if (in_array($key, $never, true) || str_starts_with($module['namespace'], self::OWN)) {
                continue;
            }
            foreach (ModuleActions::of($key) as $action => $entry) {
                if (($entry['approval'] ?? null) !== false) {
                    $out["{$key}.{$action}"] = new ModuleActionApproval($key, $action);
                }
            }
            foreach (ModuleOperations::of($key) as $operation => $entry) {
                if (($entry['approval'] ?? null) !== false) {
                    $out["{$key}.{$operation}"] = new ModuleOperationApproval($key, $operation);
                }
            }
            foreach ($saves as $save => $modules) {
                if (in_array($key, $modules, true)) {
                    $out["{$key}.{$save}"] = new ModuleSaveApproval($key, $save);
                }
            }
            if (in_array($key, $deletes, true)) {
                $out["{$key}.".ModuleDeletes::KEY] = new ModuleDeleteApproval($key);
            }
        }
        foreach (ModuleRegistry::enabled() as $module) {
            foreach ($module['manifest']['approval_actions'] ?? [] as $class) {
                $out[app($class)->permission()] = $class;
            }
        }

        return $out;
    }

    /** @return list<string> the actions a new organization starts with switched on, by permission: those marked so, and hand-written ones */
    public static function startOn(): array
    {
        $out = array_keys(self::$registered);
        foreach (ModuleRegistry::enabled() as $key => $module) {
            foreach (ModuleActions::of($key) + ModuleOperations::of($key) + [ModuleDeletes::KEY => ModuleDeletes::entry($key), ModuleSaves::CREATE => ModuleSaves::entry($key, ModuleSaves::CREATE), ModuleSaves::EDIT => ModuleSaves::entry($key, ModuleSaves::EDIT)] as $action => $entry) {
                if (in_array($entry['approval'] ?? null, [true, 'on'], true)) {
                    $out[] = "{$key}.{$action}";
                }
            }
            foreach ($module['manifest']['approval_actions'] ?? [] as $class) {
                $out[] = app($class)->permission();
            }
        }

        return array_values(array_intersect(array_keys(self::all()), $out));
    }

    /** @param  class-string<ApprovalAction>|null  $class  null removes it */
    public static function register(string $permission, ?string $class): void
    {
        if ($class === null) {
            unset(self::$registered[$permission]);
        } else {
            self::$registered[$permission] = $class;
        }
    }

    public static function for(string $permission): ?ApprovalAction
    {
        $class = self::all()[$permission] ?? null;

        return $class ? self::make($class) : null;
    }

    /** @param  class-string<ApprovalAction>|ApprovalAction  $action */
    public static function make(string|ApprovalAction $action): ApprovalAction
    {
        return is_string($action) ? app($action) : $action;
    }

    /** The registered action whose workflow is the request type with this code (request_types.code). */
    public static function forCode(string $code): ?ApprovalAction
    {
        foreach (self::all() as $class) {
            $action = self::make($class);
            if ($action->requestTypeCode() === $code) {
                return $action;
            }
        }

        return null;
    }
}
