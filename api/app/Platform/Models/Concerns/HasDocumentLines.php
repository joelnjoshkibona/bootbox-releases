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
 * Every scaffolded create and edit saves them with the header (BaseService::saveDocumentLines); they go with it when it
 * is deleted.
 */
trait HasDocumentLines
{
    public static function bootHasDocumentLines(): void
    {
        static::deleting(fn ($document) => $document->lines()->get()->each->delete());
    }

    public function lines(): HasMany
    {
        return $this->hasMany(static::LINES['model'], static::LINES['key'])->orderBy('position');
    }
}
