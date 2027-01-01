<?php

namespace App\Modules\Core\Work\Reports;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * A saved view of a report: its `state` (filters, sort, columns, pins, totals, grouping, and the chart with whether it shows; never the search) under
 * a name. A view is its owner's; shared, everyone in the organization who may open the report can use it.
 */
class ReportViewsModel extends BaseModel
{
    use BelongsToOrganization;

    public const TABLE = 'report_views';

    protected $table = self::TABLE;

    protected $casts = [
        'shared' => 'boolean',
        'is_default' => 'boolean',
        'state' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    /** The views of a report the signed-in user can use: their own and the shared ones. */
    public function scopeUsableBy(Builder $query, string $reportKey, int $userId): Builder
    {
        return $query->where('report_key', $reportKey)
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('shared', true));
    }

    /** As the viewer reads it. */
    public function toView(int $userId): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'shared' => $this->shared,
            'is_default' => $this->is_default,
            'mine' => (int) $this->user_id === $userId,
            'owner' => $this->user?->name,
            'state' => $this->state,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
