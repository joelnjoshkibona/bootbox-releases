<?php

namespace App\Modules\Kernel\System\WorkflowStatuses;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * A record in a workflow: it holds `<workflow>_status_id` and declares `public const WORKFLOW = '<workflow>';`.
 * Code compares the status's code, never its label: `$task->statusCode() === 'done'`, `TasksModel::whereStatus('open')`.
 * A record created without a status starts in the first one.
 */
trait HasWorkflowStatus
{
    /** A record created without a status starts in the workflow's first. */
    public static function bootHasWorkflowStatus(): void
    {
        static::creating(function ($model) {
            static::ensureStatusColumn($model);
            if ($model->getAttribute(static::statusColumn()) === null) {
                $model->setAttribute(static::statusColumn(), static::initialStatusId());
            }
        });
    }

    /** @var array<string, true> the tables already found to hold their status column */
    private static array $statusColumnChecked = [];

    /**
     * A table without `<workflow>_status_id` would fail later with a database error far from the cause: say what is
     * missing the first time a record is created, once per table.
     */
    private static function ensureStatusColumn($model): void
    {
        $table = $model->getTable();
        if (isset(self::$statusColumnChecked[$table])) {
            return;
        }
        if (! Schema::hasColumn($table, static::statusColumn())) {
            throw new LogicException(static::class." is in the workflow '".static::WORKFLOW."', so its table {$table} needs the column ".static::statusColumn().'.');
        }
        self::$statusColumnChecked[$table] = true;
    }

    public static function statusColumn(): string
    {
        return static::WORKFLOW.'_status_id';
    }

    public function statusCode(): ?string
    {
        $id = $this->getAttribute(static::statusColumn());

        return app(WorkflowStatuses::class)->code(static::WORKFLOW, $id === null ? null : (int) $id);
    }

    public function scopeWhereStatus(Builder $query, string ...$codes): Builder
    {
        $statuses = app(WorkflowStatuses::class);

        return $query->whereIn($this->qualifyColumn(static::statusColumn()), array_map(fn (string $c) => $statuses->id(static::WORKFLOW, $c), $codes));
    }

    /** The status a new record starts in: the first in the declared order. */
    public static function initialStatusId(): int
    {
        return (int) app(WorkflowStatuses::class)->rows(static::WORKFLOW)->first()?->id;
    }
}
