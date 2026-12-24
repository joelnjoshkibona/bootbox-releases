<?php

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(StatusesModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name', 100)->unique();
            $table->string('color', 20)->default('#6b7280');
            $table->text('description')->nullable();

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
            $table->index(['uuid'], 'idx_statuses_uuid');
            $table->index(['deleted_at'], 'idx_statuses_deleted_at');
            $table->index(['created_by_id'], 'idx_statuses_created_by_id');
            $table->index(['updated_by_id'], 'idx_statuses_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['name'], 'idx_statuses_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(StatusesModel::TABLE);
    }
};
