<?php

namespace App\Modules\Kernel\Organizations\Organizations\Traits;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Places\Locations\LocationsModel;

/**
 * An organization-scoped model: scoped to the current organization, and organization_id is filled on
 * create from, in order, the row's own location (location_id), the current organization.
 * Models with shared rows set $sharesNullOrganizationRows = true and may keep it NULL.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model) {
            if ($model->organization_id !== null) {
                return;
            }

            if (! empty($model->location_id)) {
                $model->organization_id = LocationsModel::withoutGlobalScope(OrganizationScope::class)
                    ->whereKey($model->location_id)->value('organization_id');
            }

            $model->organization_id ??= CurrentOrganization::instance()->id();
        });
    }

    public static function sharesNullOrganizationRows(): bool
    {
        return property_exists(static::class, 'sharesNullOrganizationRows') && static::$sharesNullOrganizationRows;
    }

    public function organization()
    {
        return $this->belongsTo(LocationsModel::class, 'organization_id')->withoutGlobalScope(OrganizationScope::class);
    }
}
