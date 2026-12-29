<?php

namespace App\Platform\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * a document whose lines live in its own module (a `{table}_lines` table, a line model, no routes of their own).
 * The model declares them:
 *
 *   public const LINES = ['model' => QuotesLineModel::class, 'key' => 'quote_id', 'columns' => ['item_id', 'qty', 'price', 'disc', 'vat'],
 *                         'kind' => 'sale', 'prices_include_vat' => false, 'editable_status' => 'draft'];
 *
 * 'vat' => 'beside' shows each line's amount before VAT with its own VAT beside it; 'vat' => 'none' is a business that
 * charges no VAT. 'discount' => 'amount' makes `disc` an amount of money, up to the line's own amount. When that depends on the document (the business it is sent from), the model says it in lineVat().
 *
 * Every scaffolded create and edit saves them with the header (BaseService::saveDocumentLines); they go with it when it
 * is deleted and come back when it is restored.
 */
trait HasDocumentLines
{
    public static function bootHasDocumentLines(): void
    {
        static::deleting(function ($document) {
            $kept = method_exists($document, 'isForceDeleting') && ! $document->isForceDeleting();
            // Lines with no trash of their own would be gone for good while their document can still be restored.
            if ($kept && ! method_exists(static::LINES['model'], 'bootSoftDeletes')) {
                return;
            }
            $document->lines()->get()->each->delete();
        });
        static::registerModelEvent('restoring', function ($document) {
            if (method_exists(static::LINES['model'], 'bootSoftDeletes') && $document->deleted_at) {
                // Those deleted with it: a line taken off the document earlier stays off. (A second for the two writes.)
                $document->lines()->onlyTrashed()->where('deleted_at', '>=', $document->deleted_at->copy()->subSecond())->get()->each->restore();
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(static::LINES['model'], static::LINES['key'])->orderBy('position');
    }

    /** How VAT shows on this document: '' (as the prices say), 'beside' or 'none' (LineMaths). Read with the header as it is being saved. */
    public function lineVat(): string
    {
        return static::LINES['vat'] ?? '';
    }
}
