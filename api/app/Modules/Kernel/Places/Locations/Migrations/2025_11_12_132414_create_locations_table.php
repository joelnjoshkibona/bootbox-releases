<?php

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create(LocationsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name', 255)->unique();
            $table->string('code', 255)->unique();
            $table->foreignId('location_type_id');
            $table->foreignId('parent_id')->nullable();
            $table->foreignId('status_id')->default(1);

            // Audit fields
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Indexes
            // REQUIRED INDEXES
            $table->index(['uuid'], 'idx_locations_uuid');
            $table->index(['deleted_at'], 'idx_locations_deleted_at');
            $table->index(['created_by_id'], 'idx_locations_created_by_id');
            $table->index(['updated_by_id'], 'idx_locations_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['location_type_id'], 'idx_locations_location_type_id');
            $table->index(['status_id'], 'idx_locations_status_id');
            $table->index(['parent_id'], 'idx_locations_parent_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(LocationsModel::TABLE);
    }
};
