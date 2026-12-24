<?php

namespace App\Platform\Reports;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use WeakMap;

/**
 * One row of a report: a plain model over the report's source as a subquery (`report_rows`), so the list contract
 * (ListServiceTrait) filters, sorts, pages and counts it like any module's list. Never saved. A report that works its
 * rows out in code (Report::rows()) is read once per report object, which lives for the request or the export job,
 * and kept for rowsCacheSeconds() when it asks for that.
 */
final class ReportRow extends Model
{
    public const TABLE = 'report_rows';

    protected $table = self::TABLE;

    protected $guarded = [];

    public $timestamps = false;

    /** @var WeakMap<Report, list<array<string, mixed>>>|null */
    private static ?WeakMap $computed = null;

    public static function over(Report $report): Builder
    {
        $model = new self;
        $model->setKeyName($report->rowKey());

        return $model->newQuery()->fromSub($report->computesRows() ? self::literal($report) : $report->source(), self::TABLE);
    }

    private static function literal(Report $report): \Illuminate\Database\Query\Builder
    {
        $columns = [$report->rowKey() => 'key'] + array_column($report->normalizedFields(), 'type', 'key');

        return LiteralRows::query($columns, self::computed($report));
    }

    /** @return list<array<string, mixed>> */
    private static function computed(Report $report): array
    {
        self::$computed ??= new WeakMap;
        if (! isset(self::$computed[$report])) {
            $work = fn () => array_values(array_map(fn ($r) => (array) $r, is_array($rows = $report->rows()) ? $rows : iterator_to_array($rows, false)));
            $seconds = $report->rowsCacheSeconds();
            self::$computed[$report] = $seconds > 0
                ? Cache::remember('report-rows:'.$report->key().':'.(CurrentOrganization::instance()->id() ?? 0).':'.(Auth::id() ?? 0), $seconds, $work)
                : $work();
        }

        return self::$computed[$report];
    }
}
