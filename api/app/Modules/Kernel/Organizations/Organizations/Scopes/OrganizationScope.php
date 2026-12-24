<?php

namespace App\Modules\Kernel\Organizations\Organizations\Scopes;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Narrows every query on an organization-scoped model to the current organization. Models whose shared rows
 * keep organization_id NULL (system roles, location types, app-wide settings) also see those.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $organizationId = CurrentOrganization::instance()->id();

        if ($organizationId === null) {
            return;
        }

        $column = $model->qualifyColumn('organization_id');

        if ($model::sharesNullOrganizationRows()) {
            $builder->where(fn (Builder $q) => $q->where($column, $organizationId)->orWhereNull($column));
        } else {
            $builder->where($column, $organizationId);
        }
    }
}
