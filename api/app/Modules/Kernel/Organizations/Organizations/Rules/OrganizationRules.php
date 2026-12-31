<?php

namespace App\Modules\Kernel\Organizations\Organizations\Rules;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * exists/unique for organization-scoped tables. The built-in rules query the table directly, so they
 * would accept another organization's ids and clash with its names. These add the current
 * organization; tables with shared rows (system roles, location types, app-wide settings) also
 * match organization_id NULL. Without a current organization they behave like the built-ins.
 *
 *   exists_in_org:table,column
 *   unique_in_org:table,column[,ignoreId]
 */
class OrganizationRules
{
    public const SHARED_TABLES = ['roles', 'location_types', 'settings'];

    /** @var array<string, bool> whether a table keeps its deleted rows */
    private static array $trashes = [];

    public static function register(): void
    {
        self::$trashes = [];

        Validator::extend('exists_in_org', function ($attribute, $value, array $parameters) {
            [$table, $column] = [$parameters[0], $parameters[1] ?? 'id'];
            $values = array_values(array_unique((array) $value));

            $query = static::scoped(DB::table($table), $table);
            if (self::$trashes[$table] ??= Schema::hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at'); // a record in the trash is not one to point at
            }

            return $query->whereIn($column, $values)->distinct()->count($column) === count($values);
        }, __('validation.exists'));

        Validator::extend('unique_in_org', function ($attribute, $value, array $parameters) {
            [$table, $column, $ignore] = [$parameters[0], $parameters[1] ?? $attribute, $parameters[2] ?? null];
            $query = DB::table($table)->where($column, $value);
            $organizationId = CurrentOrganization::instance()->id();
            // Uniqueness is per organization: shared rows do not block an organization's own name.
            $organizationId === null ? $query->whereNull('organization_id') : $query->where('organization_id', $organizationId);
            if ($ignore !== null && $ignore !== '' && strtoupper($ignore) !== 'NULL') {
                $query->where('id', '!=', $ignore);
            }

            return ! $query->exists();
        }, __('validation.unique'));
    }

    protected static function scoped(Builder $query, string $table): Builder
    {
        $organizationId = CurrentOrganization::instance()->id();

        if ($organizationId === null) {
            return $query;
        }

        return in_array($table, static::SHARED_TABLES, true)
            ? $query->where(fn ($q) => $q->where('organization_id', $organizationId)->orWhereNull('organization_id'))
            : $query->where('organization_id', $organizationId);
    }
}
