<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Platform\Reports\Report;
use App\Platform\Support\Export\CsvFile;
use App\Platform\Support\Export\ListExport;
use App\Platform\Support\Languages;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

/**
 * Writes a report's view to a file (a report export, run in the background by GenerateReportJob): every row the view's filters
 * and search match, in its sort, with its columns in their order; grouped views gather each group's rows under a
 * group row with its count and subtotals; a totals row closes the file. Totals and subtotals are the server's own
 * (ReportRowsService::aggregate and groups), the same figures the viewer shows. Excel keeps numbers as numbers.
 */
final class ReportViewExportService
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    /** A PDF of more rows than this is refused at the start: it would be too slow to make and to read. */
    public const PDF_ROWS_LIMIT = 5000;

    /** How many of the file's first rows its run page shows. */
    public const PREVIEW_ROWS = 10;

    public const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'pdf' => 'application/pdf',
    ];

    /**
     * @param  array{format: string, filters?: array, sort?: string|null, order?: string|null, cols?: list<string>, aggs?: array<string, string>, group?: string|null, view?: string|null, lang?: string}  $params
     * @param  (callable(int $done, int $total): void)|null  $progress  told how many rows are written, as they are
     * @return array{path: string, name: string, mime: string, rows: int, size: int, preview: array{columns: list<string>, rows: list<list<string>>}}
     */
    public function write(Report $report, array $params, ?callable $progress = null): array
    {
        $lang = Languages::pick($params['lang'] ?? null);
        $service = app(ReportRowsService::class)->for($report);
        $fields = collect($report->normalizedFields())->keyBy('key');
        $cols = array_values(array_filter($params['cols'] ?? [], fn ($k) => $fields->has($k))) ?: $fields->keys()->all();
        $columns = array_map(fn ($k) => $fields[$k], $cols);
        $group = ($params['group'] ?? '') ?: null;
        $listData = ['filters' => $params['filters'] ?? [], 'params' => array_filter(['sort' => $params['sort'] ?? null, 'order' => $params['order'] ?? null])];
        if ($group) {
            $listData['group'] = $group;
        }
        $aggs = [];
        foreach ($columns as $f) {
            $a = $params['aggs'][$f['key']] ?? $f['agg'];
            if (in_array($f['type'], ['number', 'money'], true) && in_array($a, Report::AGGREGATES, true)) {
                $aggs[$f['key']] = $a;
            }
        }

        $totals = $service->aggregate([...$listData, 'aggs' => $aggs + array_fill_keys(array_diff(array_keys(array_filter($fields->all(), fn ($f) => in_array($f['type'], ['number', 'money'], true))), array_keys($aggs)), '')])['data'];
        $groups = $group ? collect($service->groups($listData, $aggs, true)['data'])->keyBy('value') : null;

        $format = $params['format'];
        $stamp = now()->format('Y-m-d');
        $base = trim(preg_replace('/[^\w .-]+/u', '', $report->name().(! empty($params['view']) ? ' - '.$params['view'] : '').' - '.$stamp)) ?: 'report';
        $name = "{$base}.{$format}";
        $path = tempnam(sys_get_temp_dir(), 'report_').'.'.$format;

        $labelOf = fn (string $key, $value) => $value === null || $value === '' ? __('reports.none', [], $lang) : (string) $value;
        $groupKey = fn ($row) => $group === null ? null : (($fields[$group]['type'] === 'date' && $row[$group] !== null) ? substr((string) $row[$group], 0, 10) : (string) ($row[$group] ?? ''));

        // the job page shows the first rows of the file, and the run's progress as its rows are written.
        $total = (int) ($totals['rows'] ?? 0);
        $preview = ['columns' => array_column($columns, 'label'), 'rows' => []];
        $done = 0;

        // Every row in the view's order, grouped rows together, handed to the writer one item at a time.
        $items = function (callable $emit) use ($service, $listData, $groupKey, $groups, $columns, $progress, $total, &$preview, &$done) {
            $current = null;
            ListExport::run(fn () => $service->execute($listData), function (array $rows) use ($emit, $groupKey, $groups, &$current, $columns, $progress, $total, &$preview, &$done) {
                foreach ($rows as $row) {
                    if ($groups !== null) {
                        $k = $groupKey($row);
                        if ($k !== $current) {
                            $current = $k;
                            $emit('group', $groups[$k] ?? ['value' => $k, 'rows' => 0, 'totals' => []]);
                        }
                    }
                    $emit('row', $row);
                    if (count($preview['rows']) < self::PREVIEW_ROWS) {
                        $preview['rows'][] = array_map(fn ($f) => (string) $this->cellOf($f, $row[$f['key']] ?? null), $columns);
                    }
                }
                $done += count($rows);
                if ($progress) {
                    $progress($done, max($total, $done));
                }
            });
        };

        try {
            $rows = match ($format) {
                'csv' => $this->csv($path, $columns, $items, $totals, $group ? $fields[$group] : null, $labelOf, $lang),
                'xlsx' => $this->xlsx($path, $columns, $items, $totals, $group ? $fields[$group] : null, $labelOf, $lang),
                'pdf' => $this->pdf($path, $report, $params, $columns, $items, $totals, $group ? $fields[$group] : null, $labelOf, $lang),
            };
        } catch (\Throwable $e) {
            // stopped part way (canceled, or failed): the half-written file goes
            @unlink($path);

            throw $e;
        }

        return ['path' => $path, 'name' => $name, 'mime' => self::MIME[$format], 'rows' => $rows, 'size' => (int) filesize($path), 'preview' => $preview];
    }

    private function groupLabel(?array $groupField, array $g, callable $labelOf, string $lang): string
    {
        return __('reports.group', ['field' => $groupField['label'], 'value' => $labelOf($groupField['key'], $g['value'])], $lang)
            .' · '.trans_choice('reports.rows', $g['rows'], ['n' => number_format($g['rows'])], $lang);
    }

    /**
     * The cells of a group or totals row: each total under its column, and the label in the first column that has no
     * total (when every column has one, the first column reads "label: value").
     */
    private function summaryCells(array $columns, string $label, array $totals): array
    {
        $cells = array_map(fn ($f) => $totals[$f['key']]['value'] ?? null, $columns);
        $free = array_search(null, $cells, true);
        if ($free === false) {
            $cells[0] = $label.': '.$cells[0];
        } else {
            $cells[$free] = $label;
        }

        return $cells;
    }

    private function cellOf(array $f, mixed $v): mixed
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (in_array($f['type'], ['number', 'money'], true) && is_numeric($v)) {
            return $v + 0;
        }

        return $f['type'] === 'date' ? substr((string) $v, 0, 10) : $v;
    }

    private function csv(string $path, array $columns, callable $items, array $totals, ?array $groupField, callable $labelOf, string $lang): int
    {
        $out = fopen($path, 'w');
        fwrite($out, CsvFile::line(array_column($columns, 'label')));
        $n = 0;
        $items(function (string $kind, array $item) use ($out, $columns, &$n, $groupField, $labelOf, $lang) {
            if ($kind === 'group') {
                fwrite($out, "\n".CsvFile::line($this->summaryCells($columns, $this->groupLabel($groupField, $item, $labelOf, $lang), $item['totals'])));

                return;
            }
            $n++;
            fwrite($out, "\n".CsvFile::line(array_map(fn ($f) => $this->cellOf($f, $item[$f['key']] ?? null), $columns)));
        });
        if ($totals['totals'] ?? []) {
            fwrite($out, "\n".CsvFile::line($this->summaryCells($columns, __('reports.total', [], $lang), $totals['totals'])));
        }
        fclose($out);

        return $n;
    }

    private function xlsx(string $path, array $columns, callable $items, array $totals, ?array $groupField, callable $labelOf, string $lang): int
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Report');
        foreach ($columns as $i => $f) {
            $sheet->setCellValue([$i + 1, 1], $f['label']);
        }
        $last = count($columns);
        $sheet->getStyle([1, 1, $last, 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $r = 1;
        $n = 0;
        $bold = function (int $row, string $fill) use ($sheet, $last) {
            $style = $sheet->getStyle([1, $row, $last, $row]);
            $style->getFont()->setBold(true);
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fill);
        };
        $items(function (string $kind, array $item) use ($sheet, $columns, &$r, &$n, $bold, $groupField, $labelOf, $lang) {
            $r++;
            if ($kind === 'group') {
                foreach ($this->summaryCells($columns, $this->groupLabel($groupField, $item, $labelOf, $lang), $item['totals']) as $i => $v) {
                    $sheet->setCellValue([$i + 1, $r], $v);
                }
                $bold($r, 'EEF2F7');

                return;
            }
            $n++;
            foreach ($columns as $i => $f) {
                $sheet->setCellValue([$i + 1, $r], $this->cellOf($f, $item[$f['key']] ?? null));
            }
        });
        if ($totals['totals'] ?? []) {
            $r++;
            foreach ($this->summaryCells($columns, __('reports.total', [], $lang), $totals['totals']) as $i => $v) {
                $sheet->setCellValue([$i + 1, $r], $v);
            }
            $bold($r, 'E2E8F0');
        }
        foreach ($columns as $i => $f) {
            if (in_array($f['type'], ['number', 'money'], true)) {
                $sheet->getStyle([$i + 1, 2, $i + 1, max(2, $r)])->getNumberFormat()->setFormatCode($f['type'] === 'money' ? '#,##0' : '#,##0.##');
            }
            $sheet->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }
        (new XlsxWriter($book))->save($path);
        $book->disconnectWorksheets();

        return $n;
    }

    private function pdf(string $path, Report $report, array $params, array $columns, callable $items, array $totals, ?array $groupField, callable $labelOf, string $lang): int
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = fn (array $f, $v) => $v === null || $v === '' ? '' : (in_array($f['type'], ['number', 'money'], true) && is_numeric($v) ? number_format(round((float) $v, 2), floor(round((float) $v, 2)) == round((float) $v, 2) ? 0 : 2) : $v);
        $right = fn (array $f) => in_array($f['type'], ['number', 'money'], true) ? ' class="n"' : '';
        $title = $report->name().(! empty($params['view']) ? ' · '.$params['view'] : '');
        $html = '<html><head><meta charset="utf-8"><style>
            body{font-family:DejaVu Sans,Arial,sans-serif;font-size:9px;color:#111}
            h1{font-size:14px;margin:0 0 2px}p{margin:0 0 8px;color:#555}
            table{width:100%;border-collapse:collapse}
            th,td{border-bottom:1px solid #e5e7eb;padding:4px 6px;text-align:left}
            th{background:#f1f5f9;font-weight:bold}.n{text-align:right}
            tr.g td{background:#eef2f7;font-weight:bold}tr.t td{background:#e2e8f0;font-weight:bold;border-top:2px solid #94a3b8}
        </style></head><body>';
        $html .= '<h1>'.$e($title).'</h1><p>'.$e(__('reports.generated', ['report' => $report->name(), 'when' => now()->format('Y-m-d H:i')], $lang)).'</p>';
        $html .= '<table><thead><tr>';
        foreach ($columns as $f) {
            $html .= '<th'.$right($f).'>'.$e($f['label']).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        $n = 0;
        $summary = function (string $class, array $cells) use ($columns, $e, $num, $right) {
            $out = '<tr class="'.$class.'">';
            foreach ($columns as $i => $f) {
                $v = $cells[$i] ?? '';
                $out .= '<td'.(is_numeric($v) ? $right($f) : '').'>'.$e(is_numeric($v) ? $num($f, $v) : $v).'</td>';
            }

            return $out.'</tr>';
        };
        $items(function (string $kind, array $item) use (&$html, &$n, $columns, $e, $num, $right, $summary, $groupField, $labelOf, $lang) {
            if ($kind === 'group') {
                $html .= $summary('g', $this->summaryCells($columns, $this->groupLabel($groupField, $item, $labelOf, $lang), $item['totals']));

                return;
            }
            $n++;
            $html .= '<tr>';
            foreach ($columns as $f) {
                $html .= '<td'.$right($f).'>'.$e($num($f, $this->cellOf($f, $item[$f['key']] ?? null))).'</td>';
            }
            $html .= '</tr>';
        });
        if ($totals['totals'] ?? []) {
            $html .= $summary('t', $this->summaryCells($columns, __('reports.total', [], $lang), $totals['totals']));
        }
        $html .= '</tbody></table></body></html>';
        file_put_contents($path, Pdf::loadHTML($html)->setPaper('a4', 'landscape')->output());

        return $n;
    }
}
