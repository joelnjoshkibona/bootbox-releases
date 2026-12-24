<?php

use App\Modules\Core\Places\Wards\WardsModel;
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
        Schema::create(WardsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name', 255);
            $table->string('code', 255);
            $table->string('district', 255);
            $table->unsignedBigInteger('district_id');
            $table->string('district_code', 255);
            $table->unsignedBigInteger('region_id');
            $table->string('region_code', 255);
            $table->string('region', 255);

            // Audit fields
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Indexes - REQUIRED INDEXES
            $table->index(['uuid'], 'idx_wards_uuid');
            $table->index(['deleted_at'], 'idx_wards_deleted_at');
            $table->index(['created_by_id'], 'idx_wards_created_by_id');
            $table->index(['updated_by_id'], 'idx_wards_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['name'], 'idx_wards_name');
            $table->index(['code'], 'idx_wards_code');
            $table->index(['district'], 'idx_wards_district');
            $table->index(['district_id'], 'idx_wards_district_id');
            $table->index(['region_id'], 'idx_wards_region_id');
            $table->index(['region'], 'idx_wards_region');

            // COMPOSITE INDEX
            $table->index(['region_id', 'district_id'], 'idx_wards_region_district');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(WardsModel::TABLE);
    }
};
