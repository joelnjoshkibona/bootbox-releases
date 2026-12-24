<?php

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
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
        Schema::create(UserLocationsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Business fields (relationship fields)
            $table->foreignId('user_id');
            $table->foreignId('location_id');
            $table->unsignedBigInteger('role_id');
            $table->boolean('is_primary')->default(false);
            $table->json('roles')->nullable();
            $table->json('granted_permissions')->nullable();
            $table->json('denied_permissions')->nullable();

            // Audit fields
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes (single UUID field, not duplicate)
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Indexes - REQUIRED INDEXES
            $table->index(['uuid'], 'idx_user_locations_uuid');
            $table->index(['deleted_at'], 'idx_user_locations_deleted_at');
            $table->index(['created_by_id'], 'idx_user_locations_created_by_id');
            $table->index(['updated_by_id'], 'idx_user_locations_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['user_id'], 'idx_user_locations_user_id');
            $table->index(['location_id'], 'idx_user_locations_location_id');
            $table->index(['role_id'], 'idx_user_locations_role_id');
            $table->index(['is_primary'], 'idx_user_locations_is_primary');

            // COMPOSITE INDEX
            $table->index(['user_id', 'location_id'], 'idx_user_locations_user_location');

            // UNIQUE CONSTRAINT
            $table->unique(['user_id', 'location_id'], 'uq_user_locations_pair');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(UserLocationsModel::TABLE);
    }
};
