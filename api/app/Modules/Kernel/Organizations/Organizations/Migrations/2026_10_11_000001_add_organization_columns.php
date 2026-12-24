<?php

use App\Modules\Kernel\Organizations\Organizations\OrganizationBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * an organization is a root location. Every organization-scoped table gets organization_id (the root
 * location's id) and its unique keys become per organization; roots get a slug for /{org} and
 * the X-Organization header. organization_id stays nullable in the schema because shared rows
 * (system roles, location types, app-wide settings) keep it NULL; BelongsToOrganization fills it
 * on every insert into one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->string('slug', 100)->nullable()->unique('locations_slug_unique')->after('code');
            $table->dropUnique('locations_name_unique');
            $table->dropUnique('locations_code_unique');
            $table->unique(['organization_id', 'name'], 'locations_org_name_unique');
            $table->unique(['organization_id', 'code'], 'locations_org_code_unique');
        });

        Schema::table('location_types', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->dropUnique('location_types_name_unique');
            $table->dropUnique('location_types_code_unique');
            $table->unique(['organization_id', 'name'], 'location_types_org_name_unique');
            $table->unique(['organization_id', 'code'], 'location_types_org_code_unique');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->dropUnique('roles_name_unique');
            $table->unique(['organization_id', 'name'], 'roles_org_name_unique');
        });

        Schema::table('request_types', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->dropUnique('request_types_name_unique');
            $table->dropUnique('request_types_code_unique');
            $table->unique(['organization_id', 'name'], 'request_types_org_name_unique');
            $table->unique(['organization_id', 'code'], 'request_types_org_code_unique');
        });

        Schema::table('requests', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->dropUnique('requests_number_unique');
            $table->unique(['organization_id', 'number'], 'requests_org_number_unique');
        });

        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->index(['organization_id'], 'approval_delegations_org_index');
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->dropUnique('settings_key_unique');
            $table->unique(['organization_id', 'key'], 'settings_org_key_unique');
        });

        OrganizationBackfill::run();
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropUnique('settings_org_key_unique');
            $table->unique('key', 'settings_key_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->dropIndex('approval_delegations_org_index');
            $table->dropColumn('organization_id');
        });
        Schema::table('requests', function (Blueprint $table) {
            $table->dropUnique('requests_org_number_unique');
            $table->unique('number', 'requests_number_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('request_types', function (Blueprint $table) {
            $table->dropUnique('request_types_org_name_unique');
            $table->dropUnique('request_types_org_code_unique');
            $table->unique('name', 'request_types_name_unique');
            $table->unique('code', 'request_types_code_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_org_name_unique');
            $table->unique('name', 'roles_name_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('location_types', function (Blueprint $table) {
            $table->dropUnique('location_types_org_name_unique');
            $table->dropUnique('location_types_org_code_unique');
            $table->unique('name', 'location_types_name_unique');
            $table->unique('code', 'location_types_code_unique');
            $table->dropColumn('organization_id');
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_org_name_unique');
            $table->dropUnique('locations_org_code_unique');
            $table->dropUnique('locations_slug_unique');
            $table->unique('name', 'locations_name_unique');
            $table->unique('code', 'locations_code_unique');
            $table->dropColumn(['organization_id', 'slug']);
        });
    }
};
