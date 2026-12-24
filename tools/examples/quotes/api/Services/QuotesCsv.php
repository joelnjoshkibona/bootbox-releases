<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListCsv;

/** GET /quotes/list/export (at once) or POST (a run, made in the background): the list's whole view as a file, its rows the list service's own. */
class QuotesCsv extends ListCsv
{
    protected string $service = QuotesListService::class;

    public function columns(ExportView $view, ExportText $t): array
    {
        // @generated:csv-columns begin
        $status = self::statuses('quote', $t);

        return [
            [$t->t('quotes.columns.customer'), fn (array $r) => $r['customer']],
            [$t->t('quotes.columns.number'), fn (array $r) => $r['number']],
            [$t->t('quotes.columns.total'), fn (array $r) => ExportText::fixed($r['total'])],
            [$t->t('quotes.columns.status'), fn (array $r) => $status[$r['quote_status_id']] ?? ''],
            [$t->t('quotes.columns.validUntil'), fn (array $r) => $t->day($r['valid_until'])],
            [$t->t('quotes.columns.created'), fn (array $r) => $t->day($r['created_at'])],
        ];
        // @generated:csv-columns end
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName($t->t('quotes.title'));
    }
}
