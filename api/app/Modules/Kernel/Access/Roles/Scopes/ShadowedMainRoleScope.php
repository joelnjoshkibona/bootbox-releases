<?php

namespace App\Modules\Kernel\Access\Roles\Scopes;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Main roles copied per organization: once the current organization has its own copy of a main role
 * (same name, role_type system), the shared row (organization_id NULL) is hidden so a role list,
 * view, holders, catalog or KPI count shows the organization's copy INSTEAD of the shared row.
 */
class ShadowedMainRoleScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $organizationId = CurrentOrganization::instance()->id();

        if ($organizationId === null) {
            return;
        }

        $table = $model->getTable();

        $builder->where(function (Builder $q) use ($table, $organizationId) {
            $q->whereNotNull("{$table}.organization_id")
                ->orWhere("{$table}.role_type", '!=', 'system')
                ->orWhereNotExists(function ($sub) use ($table, $organizationId) {
                    $sub->selectRaw('1')->from("{$table} as own_copy")
                        ->whereColumn('own_copy.name', "{$table}.name")
                        ->where('own_copy.role_type', 'system')
                        ->where('own_copy.organization_id', $organizationId)
                        ->whereNull('own_copy.deleted_at');
                });
        });
    }
}
