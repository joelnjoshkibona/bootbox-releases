<?php

namespace App\Platform\Support\Export;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET {list}/export: the whole file of a list's current view, built on the server and streamed as CSV.
 * One controller for every list: each route sits beside its list route with the same permission middleware and names
 * its ListCsv in the route defaults (`->defaults('csv', SalesCsv::class)`).
 *
 * The header line is written first, then each chunk of rows as it is read, so neither the query nor the file is
 * ever held whole. The organization is carried into the stream (it runs after the middleware has returned).
 */
class ListExportController
{
    public function __invoke(Request $request): StreamedResponse|JsonResponse
    {
        $class = $request->route('csv');
        abort_unless(is_string($class) && is_subclass_of($class, ListCsv::class), 404);

        /** @var ListCsv $csv */
        $csv = app($class);
        $view = ExportView::from($request);
        $text = ExportText::current();
        $name = $csv->fileName($view, $text);

        // POST: a run made in the background (its page, a notification when ready); GET, or no runs: the file at once
        if ($request->isMethod('post') && app()->bound(ListExportRuns::class)) {
            $permission = null;
            foreach ($request->route()->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'permission:')) {
                    $permission = substr($m, strlen('permission:'));
                }
            }

            return response()->json(Helpers::success(app(ListExportRuns::class)->start($class, $view, $name, $permission), 'We will let you know when it is ready', 202), 202);
        }
        $columns = $csv->columns($view, $text);
        $organization = CurrentOrganization::instance()->get();

        return response()->stream(function () use ($csv, $view, $columns, $organization) {
            $write = function () use ($csv, $view, $columns) {
                echo CsvFile::line(array_column($columns, 0));
                $cells = array_column($columns, 1);
                $csv->rows($view, function (array $rows) use ($cells) {
                    $out = '';
                    foreach ($rows as $row) {
                        $out .= "\n".CsvFile::line(array_map(fn ($cell) => $cell($row), $cells));
                    }
                    echo $out;
                    if (ob_get_level() === 0) {
                        flush();
                    }
                });
            };
            $organization ? CurrentOrganization::instance()->run($organization, $write) : $write();
        }, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
