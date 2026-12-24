<?php

use App\Modules\Kernel\Places\Countries\CountriesModel;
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
        Schema::create(CountriesModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('iso', 255)->unique();
            $table->string('name', 255)->unique();
            $table->string('nicename', 255)->nullable();
            $table->string('iso3', 255)->nullable();
            $table->string('numcode', 255)->nullable();
            $table->string('phonecode', 255)->nullable();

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
            $table->index(['uuid'], 'idx_countries_uuid');
            $table->index(['deleted_at'], 'idx_countries_deleted_at');
            $table->index(['created_by_id'], 'idx_countries_created_by_id');
            $table->index(['updated_by_id'], 'idx_countries_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['iso'], 'idx_countries_iso');
            $table->index(['name'], 'idx_countries_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(CountriesModel::TABLE);
    }
};
