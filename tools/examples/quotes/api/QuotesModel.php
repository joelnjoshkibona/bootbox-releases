<?php

namespace App\Modules\Custom\Work\Quotes;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\System\WorkflowStatuses\HasWorkflowStatus;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasDocumentLines;
use App\Platform\Models\Concerns\HasDocumentNumber;
use App\Platform\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One Quote. Scoped to the request's organization (BelongsToOrganization); takes validated data only; versioned for sync. */
class QuotesModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;
    use HasDocumentLines, HasDocumentNumber, HasWorkflowStatus;

    public const MODULE = 'Quotes';

    public const TABLE = 'quotes';

    /** its status is the quote workflow's (quote_statuses); code compares the code, never the label. */
    public const WORKFLOW = 'quote';

    /** its lines (quote_lines), saved with it by every create and edit; changed only while it is Draft. */
    public const LINES = ['model' => QuotesLineModel::class, 'key' => 'quote_id', 'columns' => ['item_id', 'qty', 'price', 'disc', 'vat'], 'kind' => 'sale', 'prices_include_vat' => false, 'editable_status' => 'draft'];

    /** its number (QT-2026-0001), made when it is created. */
    public const NUMBER = ['column' => 'number', 'prefix' => 'QT'];

    /** Its records are named by customer: what its pickers, related links and search show. */
    public const SELECT_LABEL = 'customer';

    protected $table = self::TABLE;

    protected $casts = ['created_at' => 'datetime', 'updated_at' => 'datetime', 'valid_until' => 'date:Y-m-d', 'subtotal' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2'];

    protected static function newFactory(): QuotesFactory
    {
        return QuotesFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'updated_by_id');
    }
}
