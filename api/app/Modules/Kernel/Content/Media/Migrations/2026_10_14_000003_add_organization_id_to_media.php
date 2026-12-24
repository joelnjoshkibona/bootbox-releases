<?php

use App\Modules\Kernel\Organizations\Organizations\OrganizationBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * media is an organization's data. organization_id is the uploader's primary organization, else the
 * first organization; BelongsToOrganization fills it on every new upload.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id');
            $table->index(['organization_id'], 'idx_media_organization_id');
        });

        OrganizationBackfill::run();
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex('idx_media_organization_id');
            $table->dropColumn('organization_id');
        });
    }
};
