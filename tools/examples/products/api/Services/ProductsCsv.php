<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\ListCsv;

/** GET /products/list/export (at once) or POST (a run, made in the background): the list's whole view as a file, its rows the list service's own. */
class ProductsCsv extends ListCsv
{
    protected string $service = ProductsListService::class;

    public function columns(ExportView $view, ExportText $t): array
    {
        // @generated:csv-columns begin
        return [
            [$t->t('products.columns.name'), fn (array $r) => $r['name']],
            [$t->t('products.columns.sku'), fn (array $r) => $r['sku'] ?? ''],
            [$t->t('products.columns.price'), fn (array $r) => ExportText::str($r['price'])],
            [$t->t('products.columns.created'), fn (array $r) => $t->day($r['created_at'])],
        ];
        // @generated:csv-columns end
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName($t->t('products.title'));
    }
}
