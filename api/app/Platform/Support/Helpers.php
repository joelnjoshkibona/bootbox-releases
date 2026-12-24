<?php

namespace App\Platform\Support;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ModuleActions;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class Helpers
{
    private static ?string $buildVersion = null;

    public static function getBuildVersion(): string
    {
        if (self::$buildVersion !== null) {
            return self::$buildVersion;
        }

        $path = public_path('assets/build-meta.json');

        if (file_exists($path)) {
            $meta = json_decode(file_get_contents($path), true);
            if (! empty($meta['buildNumber'])) {
                return self::$buildVersion = $meta['buildNumber'];
            }
        }

        return self::$buildVersion = (string) time();
    }

    /**
     * Get the default UUID generation expression based on database driver
     *
     * @return Expression
     */
    public static function getDefaultUuidByDriver()
    {
        $connectionName = DB::getDefaultConnection();
        $conn = DB::connection($connectionName);

        return match ($conn->getDriverName()) {
            'mysql' => DB::raw('(UUID())'),
            // A hyphenated v4 UUID, so SQLite rows pass the same 8-4-4-4-12 checks as MySQL's UUID().
            'sqlite' => DB::raw("(lower(hex(randomblob(4)) || '-' || hex(randomblob(2)) || '-4' || substr(hex(randomblob(2)), 2) || '-' || substr('89ab', 1 + (abs(random()) % 4), 1) || substr(hex(randomblob(2)), 2) || '-' || hex(randomblob(6))))"),
            default => '',
        };
    }

    /**
     * Generate and save CRUD permissions for a module
     *
     * @return void
     */
    /**
     * @param  string[]|null  $only  the actions to seed (list, create, view, edit, delete, bulkAction); null seeds all six.
     *                               A module whose routes were removed seeds only what it still serves.
     */
    public static function saveModuleCRUDPermissions(string $moduleName, ?array $only = null)
    {
        $actions = array_values(array_intersect(['list', 'create', 'view', 'edit', 'delete'], $only ?? ['list', 'create', 'view', 'edit', 'delete']));

        foreach ($actions as $action) {
            $permission = [
                'name' => "{$moduleName}.{$action}",
                'title' => "Can {$action} {$moduleName}",
                'description' => "Allows user to {$action} records in {$moduleName} module",
                'module' => $moduleName,
                'created_by_id' => UsersModel::SYSTEM,
            ];
            self::savePermission($permission);
        }

        // bulkAction is just as universal as the 5 above (every module with
        // list enabled gets one -- see generator-engine's SeederGenerator),
        // it just predates this method by a while. Kept as its own entry
        // rather than folded into $actions above so its wording stays the
        // established "Bulk Actions on X" phrasing already live in the DB
        // from every already-seeded module, instead of the generic
        // "Can bulkAction X" the loop above would otherwise produce.
        if ($only === null) {
            ModuleActions::seedPermissions($moduleName); // the module's declared actions
            if (isset(ModuleRegistry::all()[$moduleName]['manifest']['import'])) { // a module that declares an import block
                self::savePermission([
                    'name' => "{$moduleName}.import",
                    'title' => "Import {$moduleName}",
                    'description' => "Permission to import a file of {$moduleName} records",
                    'module' => $moduleName,
                    'created_by_id' => UsersModel::SYSTEM,
                ]);
            }
        }
        if ($only !== null && ! in_array('bulkAction', $only, true)) {
            return;
        }
        self::savePermission([
            'name' => "{$moduleName}.bulkAction",
            'title' => "Bulk Actions on {$moduleName}",
            'description' => "Permission to run bulk actions on {$moduleName}",
            'module' => $moduleName,
            'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    public static function savePermission(array $permission): void
    {
        if (PermissionsModel::query()->where('name', $permission['name'])->exists()) {
            return;
        }
        $permission['created_by_id'] = UsersModel::SYSTEM;
        PermissionsModel::withoutEvents(function () use ($permission) {
            PermissionsModel::query()->create($permission);
        });
    }

    /**
     * A response's message as the product says it: a message written out in English ('Record created successfully') is
     * also its own key, so a product replaces it in lang/product/<language>.json "messages" (and words it in each
     * language) without editing the code that says it. An already translated message passes through unchanged.
     */
    public static function said(string $message): string
    {
        if ($message === '') {
            return '';
        }
        $said = __($message);

        return is_string($said) ? $said : $message;
    }

    public static function success($data = null, string $message = 'Success', int $code = 200): array
    {
        return [
            'status' => true,
            'code' => $code,
            'message' => self::said($message),
            'data' => $data,
        ];
    }

    public static function error(string $message = 'Error', int $code = 400, $data = null): array
    {
        return [
            'status' => false,
            'code' => $code,
            'message' => self::said($message),
            'data' => $data,
        ];
    }

    /**
     * Return a validation error response with field-level errors.
     *
     * @param  array  $errors  Array of field => error message pairs
     * @param  string  $message  General error message
     * @param  int  $code  HTTP status code
     */
    public static function validationError(array $errors, string $message = '', int $code = 422): array
    {
        $message = $message ?: __('messages.validation_failed');

        return [
            'status' => false,
            'code' => $code,
            'message' => $message,
            'errors' => $errors,
            'data' => null,
        ];
    }

    public static function dateDifferenceInWords($date)
    {
        $now = new \DateTime;
        $targetDate = new \DateTime($date);
        $interval = $now->diff($targetDate);

        if ($interval->days == 0) {
            return 'Today';
        } elseif ($interval->days == 1) {
            return 'Yesterday';
        } elseif ($interval->days < 30) {
            return $interval->days.' days ago';
        } elseif ($interval->m == 1) {
            return 'Last month';
        } else {
            return $interval->m.' months ago';
        }
    }
}
