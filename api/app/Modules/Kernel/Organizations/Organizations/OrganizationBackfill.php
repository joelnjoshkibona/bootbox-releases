<?php

namespace App\Modules\Kernel\Organizations\Organizations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fills organization_id (and root slugs) on rows written without the model hooks: rows that
 * existed before organizations were added, and seeders that insert with the query builder.
 * Idempotent; only touches NULLs, and leaves shared rows (roles, location types, settings) alone.
 */
class OrganizationBackfill
{
    public static function run(): void
    {
        $firstRoot = DB::table('locations')->whereNull('parent_id')->orderBy('id')->value('id');

        DB::table('locations')->whereNull('parent_id')->whereNull('organization_id')->update(['organization_id' => DB::raw('id')]);

        foreach (DB::table('locations')->whereNotNull('parent_id')->whereNull('organization_id')->pluck('id') as $id) {
            $root = DB::table('location_closures as c')
                ->join('locations as l', 'l.id', '=', 'c.ancestor_id')
                ->where('c.descendant_id', $id)->whereNull('l.parent_id')
                ->value('l.id');
            DB::table('locations')->where('id', $id)->update(['organization_id' => $root ?? $firstRoot]);
        }

        foreach (DB::table('locations')->whereNull('parent_id')->whereNull('slug')->orderBy('id')->get(['id', 'name']) as $root) {
            $base = str($root->name)->slug()->value() ?: 'organization';
            $slug = $base;
            for ($i = 2; DB::table('locations')->where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            DB::table('locations')->where('id', $root->id)->update(['slug' => $slug]);
        }

        if (! $firstRoot) {
            return;
        }

        DB::table('requests')->whereNull('organization_id')->update([
            'organization_id' => DB::raw("coalesce((select organization_id from locations where locations.id = requests.location_id), {$firstRoot})"),
        ]);

        // Media: the uploader's primary organization, else the first one.
        $mediaRows = Schema::hasColumn('media', 'organization_id') ? DB::table('media')->whereNull('organization_id')->get(['id', 'created_by_id']) : [];
        foreach ($mediaRows as $media) {
            $locationId = DB::table('user_locations')->where('user_id', $media->created_by_id)->whereNull('deleted_at')
                ->orderByDesc('is_primary')->orderBy('created_at')->value('location_id');
            $organizationId = $locationId ? DB::table('locations')->where('id', $locationId)->value('organization_id') : null;
            DB::table('media')->where('id', $media->id)->update(['organization_id' => $organizationId ?: $firstRoot]);
        }

        foreach (['request_types', 'approval_delegations'] as $table) {
            DB::table($table)->whereNull('organization_id')->update(['organization_id' => $firstRoot]);
        }
    }
}
