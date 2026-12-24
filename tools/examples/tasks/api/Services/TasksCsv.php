<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListCsv;

/** GET /tasks/list/export (at once) or POST (a run, made in the background): the list's whole view as a file, its rows the list service's own. */
class TasksCsv extends ListCsv
{
    protected string $service = TasksListService::class;

    public function columns(ExportView $view, ExportText $t): array
    {
        // @generated:csv-columns begin
        $status = self::statuses('task', $t);

        return [
            [$t->t('tasks.columns.name'), fn (array $r) => $r['name']],
            [$t->t('tasks.columns.status'), fn (array $r) => $status[$r['task_status_id']] ?? ''],
            [$t->t('tasks.columns.due'), fn (array $r) => $t->day($r['due_date'])],
            [$t->t('tasks.columns.assignee'), fn (array $r) => $r['assignee']['name'] ?? ''],
            [$t->t('tasks.columns.location'), fn (array $r) => $r['location']['name'] ?? ''],
            [$t->t('tasks.columns.created'), fn (array $r) => $t->day($r['created_at'])],
        ];
        // @generated:csv-columns end
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName($t->t('tasks.title'));
    }
}
