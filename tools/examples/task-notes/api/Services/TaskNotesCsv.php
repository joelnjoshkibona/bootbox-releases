<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListCsv;

/** GET /task-notes/list/export (at once) or POST (a run, made in the background): the list's whole view as a file, its rows the list service's own. */
class TaskNotesCsv extends ListCsv
{
    protected string $service = TaskNotesListService::class;

    public function columns(ExportView $view, ExportText $t): array
    {
        // @generated:csv-columns begin
        return [
            [$t->t('taskNotes.columns.title'), fn (array $r) => $r['title']],
            [$t->t('taskNotes.columns.task'), fn (array $r) => $r['task']['name'] ?? ''],
            [$t->t('taskNotes.columns.created'), fn (array $r) => $t->day($r['created_at'])],
        ];
        // @generated:csv-columns end
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName($t->t('taskNotes.title'));
    }
}
