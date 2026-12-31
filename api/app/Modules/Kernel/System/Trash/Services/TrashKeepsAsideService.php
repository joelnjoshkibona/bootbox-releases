<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Modules\Kernel\System\Trash\TrashKeptModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a record aside as it is deleted: a module whose table cannot carry a deleted mark (another system reads it)
 * has its record really deleted, and a copy of it, with every row that went with it, written in the same save.
 */
class TrashKeepsAsideService
{
    public function __construct(private TrashRecordsService $records) {}

    /** Called as the record is being deleted: copy it and its rows, and delete the rows (the record follows). */
    public function keep(string $module, Model $record): void
    {
        $declared = TrashModuleResolver::aside()[$module];
        if (DB::transactionLevel() === 0) {
            throw new \LogicException("{$module}: a record kept aside is deleted inside a transaction (its service's), so the copy and the delete are one save");
        }
        $uuid = $record->getAttribute('uuid');
        if (! is_string($uuid) || $uuid === '') {
            throw new \LogicException("{$module}: a record kept aside needs a uuid, which the trash finds it by");
        }

        $with = [];
        foreach ($declared['with'] as $table => $column) {
            $with[$table] = $this->take($table, $column, $record->getKey());
        }
        if ($declared['keeper'] !== null) {
            foreach (app($declared['keeper'])->leaving($record) as $table => $rows) {
                $rows = array_map(fn ($row) => (array) $row, $rows);
                DB::table($table)->whereIn('id', array_column($rows, 'id'))->delete();
                $with[$table] = [...($with[$table] ?? []), ...$rows];
            }
        }

        TrashKeptModel::withTrashed()->where(['module' => $module, 'uuid' => $uuid])->forceDelete(); // an older copy of a record deleted again
        TrashKeptModel::query()->create([
            'module' => $module,
            'model' => class_basename($record),
            'record_table' => $record->getTable(),
            'record_id' => is_int($record->getKey()) ? $record->getKey() : null,
            'uuid' => $uuid,
            'organization_id' => $record->getAttribute('organization_id'),
            'label' => $this->records->label($record),
            'record' => $record->getRawOriginal(),
            'rows' => array_filter($with),
            'deleted_at' => now(),
        ]);
    }

    /** The rows of $table that point at the record, copied and deleted. */
    private function take(string $table, string $column, mixed $id): array
    {
        $rows = DB::table($table)->where($column, $id)->get()->map(fn ($row) => (array) $row)->all();
        DB::table($table)->where($column, $id)->delete();

        return $rows;
    }
}
