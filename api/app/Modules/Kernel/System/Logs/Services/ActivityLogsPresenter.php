<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * How an activity_logs row reads to a user: the short summary ("Updated role"), its icon, the record it is about,
 * and the field-by-field changes of an update. Shared by the dashboard's recent activity and the Activity pages.
 */
class ActivityLogsPresenter
{
    public const ACTION_VERBS = ['create' => 'Created', 'update' => 'Updated', 'delete' => 'Deleted', 'created' => 'Created', 'edited' => 'Edited', 'archived' => 'Archived', 'restored' => 'Restored', 'phone' => 'Changed the phone number of', 'status' => 'Changed the status of'];

    public const ACTION_ICONS = ['create' => 'Plus', 'update' => 'Pencil', 'delete' => 'Trash2', 'start' => 'Eye', 'exit' => 'EyeOff', 'login' => 'LogIn', 'approve' => 'Check', 'reject' => 'X', 'created' => 'CirclePlus', 'edited' => 'Pencil', 'archived' => 'Archive', 'restored' => 'ArchiveRestore', 'phone' => 'Phone', 'status' => 'UserCheck'];

    /** Fields that carry no meaning to a reader of a diff. */
    private const EXCLUDED_FIELDS = ['id', 'uuid', 'created_at', 'updated_at', 'deleted_at', 'created_by_id', 'updated_by_id'];

    public static function icon(string $action): string
    {
        return self::ACTION_ICONS[$action] ?? 'Activity';
    }

    /** "Updated role": the verb and the record type; a ViewAs entry is its own message. */
    public static function summary(ActivityLogsModel $log): string
    {
        if ($log->module === 'ViewAs') {
            return (string) $log->message;
        }

        return trim((self::ACTION_VERBS[$log->action] ?? Str::headline($log->action)).' '.Str::lower(self::moduleLabel((string) $log->module)));
    }

    /** "FormsModel" -> "Form", "UserLocationsModel" -> "User location". */
    public static function moduleLabel(string $module): string
    {
        return Str::headline(Str::singular(str_replace('Model', '', $module)));
    }

    /** The name, title or number of the record the entry is about (new data first, the old data for a delete). */
    public static function what(ActivityLogsModel $log): ?string
    {
        $record = self::decode($log->new_data ?? $log->old_data);

        return is_array($record) ? ($record['name'] ?? $record['title'] ?? $record['number'] ?? null) : null;
    }

    /** A JSON column as an array (an object stays an associative array), or null when it holds nothing usable. */
    public static function decode(mixed $value): ?array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * The columns the record's model hides from this reader now (a cost only some may see): who saved the record may
     * have seen more than who reads its history.
     *
     * @return list<string>
     */
    public static function hidden(ActivityLogsModel $log): array
    {
        $class = ModuleResolver::resolve(Str::beforeLast((string) $log->module, 'Model')) ?? self::modelNamed((string) $log->module);

        return $class ? (new $class)->getHidden() : [];
    }

    /**
     * A model that is not its module's own ({Module}Model): a document's line, kept in its module's folder. The entry
     * records only the class's short name, so it is looked for in each module's folder (and its Models folder).
     */
    private static function modelNamed(string $name): ?string
    {
        static $found = [];
        if (! preg_match('/^\w+$/', $name)) {
            return null;
        }
        if (! array_key_exists($name, $found)) {
            $found[$name] = null;
            foreach (ModuleRegistry::enabled() as $module) {
                foreach (["{$module['namespace']}\\{$name}", "{$module['namespace']}\\Models\\{$name}"] as $class) {
                    if (class_exists($class) && is_subclass_of($class, Model::class)) {
                        $found[$name] = $class;
                        break 2;
                    }
                }
            }
        }

        return $found[$name];
    }

    /** Logged data as this reader may see it. */
    public static function readable(ActivityLogsModel $log, mixed $data): ?array
    {
        $data = self::decode($data);

        return $data === null ? null : array_diff_key($data, array_flip(self::hidden($log)));
    }

    /**
     * What an update changed: [{field, old, new}], every field whose value differs, without the bookkeeping columns.
     *
     * @return array<int, array{field: string, old: mixed, new: mixed}>
     */
    public static function changes(ActivityLogsModel $log): array
    {
        if ($log->action !== 'update') {
            return [];
        }

        $old = self::decode($log->old_data) ?? [];
        $new = self::decode($log->new_data) ?? [];
        $changes = [];
        foreach ($new as $field => $value) {
            if (in_array($field, self::EXCLUDED_FIELDS, true) || ($old[$field] ?? null) === $value) {
                continue;
            }
            $changes[] = ['field' => (string) $field, 'old' => $old[$field] ?? null, 'new' => $value];
        }

        return $changes;
    }
}
