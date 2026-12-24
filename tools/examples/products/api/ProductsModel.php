<?php

namespace App\Modules\Custom\Work\Products;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One Product. Scoped to the request's organization (BelongsToOrganization); takes validated data only; versioned for sync. */
class ProductsModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;

    public const MODULE = 'Products';

    public const TABLE = 'products';

    protected $table = self::TABLE;

    protected $casts = ['created_at' => 'datetime', 'updated_at' => 'datetime', 'price' => 'decimal:2'];

    protected static function newFactory(): ProductsFactory
    {
        return ProductsFactory::new();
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
