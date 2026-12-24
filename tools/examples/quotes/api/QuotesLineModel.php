<?php

namespace App\Modules\Custom\Work\Quotes;

use App\Modules\Custom\Work\Products\ProductsModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** one line of a quote. It has no routes of its own: it is read with its quote and saved with it (QuotesModel::LINES). Generated: rewritten every run. */
class QuotesLineModel extends Model
{
    use SoftDeletes;

    protected $table = 'quote_lines';

    /** Only the columns QuotesModel::LINES names reach it (BaseService::saveLines). */
    protected $guarded = [];

    protected $casts = ['qty' => 'decimal:3', 'price' => 'decimal:2', 'disc' => 'decimal:2', 'vat' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(fn (self $line) => $line->uuid ??= (string) Str::uuid());
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProductsModel::class, 'item_id');
    }
}
