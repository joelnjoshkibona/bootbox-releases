<?php

namespace App\Platform\Support\Export;

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use Closure;

/**
 * One list's CSV file. The columns are declared here, on the server, once per list: a header (a key of the
 * web's strings, in the viewer's language) and how a list row gives the cell. The client names no columns, so it can
 * never ask for a database column; it sends the view (search, filters, sort, scope) as the list call does.
 *
 * The default `rows()` runs the list service's own execute() in export mode (ListExport), so the rows are exactly the
 * list's rows for that view, scoped to the organization and to what the viewer may see, every page of them.
 */
abstract class ListCsv
{
    /** The list service (ListServiceTrait) whose execute(array) answers the list endpoint. */
    protected string $service = '';

    /** @return list<array{0: string, 1: Closure(array): mixed}> header and cell of each column */
    abstract public function columns(ExportView $view, ExportText $t): array;

    abstract public function fileName(ExportView $view, ExportText $t): string;

    /** Feed $sink every row of the view, a chunk (list<array>) at a time. */
    public function rows(ExportView $view, Closure $sink): void
    {
        $service = $this->service;
        ListExport::run(fn () => app($service)->execute($view->listData()), $sink);
    }

    /** A workflow's statuses as id => name in the viewer's language: a status column's cells. */
    protected static function statuses(string $workflow, ExportText $t): array
    {
        return app(WorkflowStatuses::class)->rows($workflow)
            ->mapWithKeys(fn ($s) => [$s->id => $s->labelIn($t->locale)])
            ->all();
    }

    /** A cell from a nested row value: $r['a']['b'] ?? ''. */
    protected static function get(array $row, string $path): mixed
    {
        $v = $row;
        foreach (explode('.', $path) as $k) {
            if (! is_array($v) || ! array_key_exists($k, $v)) {
                return null;
            }
            $v = $v[$k];
        }

        return $v;
    }
}
