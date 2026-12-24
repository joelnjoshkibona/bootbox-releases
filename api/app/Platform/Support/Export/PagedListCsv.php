<?php

namespace App\Platform\Support\Export;

use Closure;

/**
 * A ListCsv for a list whose service builds its page in memory rather than through ListServiceTrait (the platform's
 * users lists: a role's holders, a location's users). `rows()` asks the service for page 1, 2, … of 100 with the
 * view's filters and sort until the last page, so the file still holds every row and one page at a time.
 */
abstract class PagedListCsv extends ListCsv
{
    /** The service's answer (Helpers::success envelope) for one page of the view. */
    abstract protected function page(ExportView $view, array $query): array;

    /** Filter keys that are the record in the path, not filters of the list (the web sends its scope as a filter). */
    protected array $pathScope = [];

    public function rows(ExportView $view, Closure $sink): void
    {
        $filters = array_diff_key($view->filters, array_flip($this->pathScope));
        for ($page = 1; ; $page++) {
            $res = $this->page($view, ['filters' => $filters, 'params' => $view->params + ['page' => $page, 'per_page' => 100]]);
            $data = (array) ($res['data'] ?? []);
            $rows = (array) ($data['data'] ?? []);
            if ($rows !== []) {
                $sink(json_decode(json_encode(array_values($rows)), true) ?? []);
            }
            if ($rows === [] || $page >= (int) ($data['meta']['last_page'] ?? 1)) {
                break;
            }
        }
    }
}
