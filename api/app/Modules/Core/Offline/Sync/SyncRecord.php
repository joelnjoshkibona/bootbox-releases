<?php

namespace App\Modules\Core\Offline\Sync;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * a record as the phone gets it, and links as the phone sends them.
 *
 * - A document (a model with LINES) travels with its lines: the feed and every push answer carry them.
 * - A link the phone made to a record made on the phone holds that record's uuid (it has no id there); before the
 *   module's own service sees a change, each such link becomes the record's id, found by uuid in the module the column
 *   points at (its BelongsTo). The same for a line's item. The queue keeps order, so that record arrived first.
 */
final class SyncRecord
{
    /** The record as the phone keeps it. */
    public static function toPhone(?Model $row): ?array
    {
        if ($row === null) {
            return null;
        }
        if (defined($row::class.'::LINES') && method_exists($row, 'lines') && ! $row->relationLoaded('lines')) {
            $row->load(self::lineRelations($row::class));
        }
        $row->loadMissing(self::links($row::class));

        return $row->toArray();
    }

    /** A query for $model's rows, with what the phone gets of each (its lines, each with its item; the records it links). */
    public static function withLines(string $model, $query)
    {
        return $query->with([...(defined($model.'::LINES') ? self::lineRelations($model) : []), ...self::links($model)]);
    }

    /**
     * The records a row links to, as its module declares them (module.json "references": column => module and label), by
     * the model's relation for each: the phone's record page shows a link by its name (rec.vendor.name), as the website's
     * view has it. Without them a synced record showed "–" for every link.
     *
     * @return list<string>
     */
    public static function links(string $model): array
    {
        $model = ltrim($model, '\\');
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (($module['namespace'] ?? null) !== null && "{$module['namespace']}\\{$key}Model" === $model) {
                $relations = array_map(fn (string $column) => Str::camel(preg_replace('/_id$/', '', $column)), array_keys((array) ($module['manifest']['references'] ?? [])));

                return array_values(array_filter($relations, fn (string $r) => method_exists($model, $r)));
            }
        }

        return [];
    }

    /** a document's lines, each with its item (its name on the record page, as the website's view has it). */
    private static function lineRelations(string $model): array
    {
        $lineModel = $model::LINES['model'] ?? null;

        return $lineModel !== null && method_exists($lineModel, 'item') ? ['lines.item'] : ['lines'];
    }

    /**
     * A change from the phone as the module's service takes it: links resolved, and a document's totals left out (the phone
     * worked them out for its own screen; the server works them out from the lines and its figures win).
     */
    public static function fromPhone(string $model, array $record): array
    {
        if (defined($model.'::LINES')) {
            unset($record['subtotal'], $record['tax'], $record['total']);
        }

        return self::resolveLinks($model, $record);
    }

    /**
     * Every link in $record that holds a uuid becomes the id of that record. A uuid that matches nothing is left as it is:
     * the module's own rules then refuse it with their reason.
     */
    public static function resolveLinks(string $model, array $record): array
    {
        $instance = new $model;
        foreach ($record as $column => $value) {
            if ($column === 'lines' && is_array($value) && defined($model.'::LINES')) {
                $lineModel = $model::LINES['model'] ?? null;
                if ($lineModel) {
                    $record['lines'] = array_map(fn ($line) => is_array($line) ? self::resolveLinks($lineModel, $line) : $line, $value);
                }

                continue;
            }
            if (! is_string($value) || is_numeric($value) || ! str_ends_with($column, '_id')) {
                continue;
            }
            $relation = Str::camel(substr($column, 0, -3));
            if (! method_exists($instance, $relation)) {
                continue;
            }
            $belongs = $instance->{$relation}();
            if (! $belongs instanceof BelongsTo || $belongs->getForeignKeyName() !== $column) {
                continue;
            }
            $id = $belongs->getRelated()->newQuery()->where('uuid', $value)->value('id');
            if ($id !== null) {
                $record[$column] = (int) $id;
            }
        }

        return $record;
    }
}
