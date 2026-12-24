<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * what an organization's copy of a main role took away from the shared default, so seeding new permissions
 * does not give them back. Existing copies are backfilled from the difference to the shared row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->json('removed_permissions')->nullable()->after('permissions');
        });

        $shared = DB::table('roles')->whereNull('organization_id')->where('role_type', 'system')->pluck('permissions', 'name');
        DB::table('roles')->whereNotNull('organization_id')->where('role_type', 'system')->orderBy('id')->each(function ($copy) use ($shared) {
            if (! isset($shared[$copy->name])) {
                return;
            }
            $removed = array_values(array_diff((array) json_decode($shared[$copy->name], true), (array) json_decode($copy->permissions ?? '[]', true)));
            DB::table('roles')->where('id', $copy->id)->update(['removed_permissions' => json_encode($removed)]);
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('removed_permissions');
        });
    }
};
