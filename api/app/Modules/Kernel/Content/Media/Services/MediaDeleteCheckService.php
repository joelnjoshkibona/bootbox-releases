<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MediaDeleteCheckService
{
    /**
     * Every table + column that holds a media id, from the modules that own them: a module declares its own in its
     * module.json ("media_references": { "table": ["column", ...] }), so a product's records count without a Core edit.
     * These are plain indexed integer columns with no database foreign key, so nothing can discover them on its own.
     *
     * @param  array<string, array>|null  $modules  ModuleRegistry entries (default: the enabled modules)
     * @return array<string, array{module: string, columns: string[]}> table => owner and columns
     */
    public function references(?array $modules = null): array
    {
        $out = [];
        foreach ($modules ?? ModuleRegistry::enabled() as $key => $module) {
            foreach ((array) ($module['manifest']['media_references'] ?? []) as $table => $columns) {
                $out[$table] = ['module' => $out[$table]['module'] ?? $key, 'columns' => array_values(array_unique(array_merge($out[$table]['columns'] ?? [], (array) $columns)))];
            }
        }

        return $out;
    }

    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException(__('UUID is required'));
            }

            $record = ($query ?? MediaModel::query())->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException(__('Record not found'));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships);

            return Helpers::success([
                'record' => $record->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(MediaModel $record): array
    {
        return $this->relationshipsOf($record);
    }

    /**
     * The declared records that still point at this file. A caller that is itself letting go of the file (the record
     * being deleted, or the one replacing it with a new upload) names its own row in $releasing, as [table, id] pairs,
     * so only the other records count. The delete check, the delete itself and the trash's force delete all read this.
     *
     * @param  array<int, array{0: string, 1: int}>  $releasing  rows that are dropping their reference
     * @return array<int, array{name: string, count: int, label: string, message: string}>
     */
    public function relationshipsOf(MediaModel $record, array $releasing = []): array
    {
        $relationships = [];

        foreach ($this->references() as $table => ['columns' => $columns]) {
            $softDeletes = Schema::hasColumn($table, 'deleted_at');
            $skip = array_values(array_map(fn ($row) => (int) $row[1], array_filter($releasing, fn ($row) => ($row[0] ?? null) === $table)));
            foreach ($columns as $column) {
                $count = DB::table($table)
                    ->when($softDeletes, fn ($q) => $q->whereNull('deleted_at'))
                    ->when($skip !== [], fn ($q) => $q->whereNotIn('id', $skip))
                    ->where($column, $record->id)
                    ->count();

                if ($count > 0) {
                    $relationships[] = [
                        'name' => "{$table}.{$column}",
                        'count' => $count,
                        'label' => ucwords(str_replace(['_', '.'], ' ', "{$table} {$column}")),
                        'message' => __('Used by :count record(s) in :table (:column).', ['count' => $count, 'table' => $table, 'column' => $column]),
                    ];
                }
            }
        }

        return $relationships;
    }

    /**
     * The refusal a delete answers when the file is still used: the same message and data the delete guard
     * (Controller::callAction) gives for a refused check, so every path reads the same.
     *
     * @return array{message: string, data: array}|null null when nothing else uses the file
     */
    public function refusal(MediaModel $record, array $releasing = []): ?array
    {
        $relationships = $this->relationshipsOf($record, $releasing);
        if ($relationships === []) {
            return null;
        }

        return [
            'message' => __('This record cannot be deleted: :reasons', ['reasons' => implode(' ', array_column($relationships, 'message'))]),
            'data' => ['record' => $record->toArray(), 'relationships' => $relationships, 'can_delete' => false],
        ];
    }
}
