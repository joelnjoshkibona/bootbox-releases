<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A location's ward, which this module adds to a location's form and page. A database made before the column moved
 * here already has it from the Locations module's migration, so it is added only when missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('locations', 'ward_id')) {
            return;
        }
        Schema::table('locations', function (Blueprint $table) {
            $table->foreignId('ward_id')->nullable()->after('address');
            $table->index(['ward_id'], 'idx_locations_ward_id');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('idx_locations_ward_id');
            $table->dropColumn('ward_id');
        });
    }
};
