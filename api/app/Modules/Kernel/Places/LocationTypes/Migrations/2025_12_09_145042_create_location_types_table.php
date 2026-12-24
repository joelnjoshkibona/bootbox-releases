<?php

use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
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
        Schema::create(LocationTypesModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name', 255)->unique();
            $table->string('code', 255)->unique();
            $table->string('color', 255)->default('black');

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
            $table->index(['uuid'], 'idx_location_types_uuid');
            $table->index(['deleted_at'], 'idx_location_types_deleted_at');
            $table->index(['created_by_id'], 'idx_location_types_created_by_id');
            $table->index(['updated_by_id'], 'idx_location_types_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['name'], 'idx_location_types_name');
            $table->index(['code'], 'idx_location_types_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(LocationTypesModel::TABLE);
    }
};
