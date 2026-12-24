<?php

use App\Modules\Kernel\Content\Media\MediaModel;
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
        Schema::create(MediaModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('original_name', 500);
            $table->string('extension', 50);
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('size');
            $table->string('file_path', 1000);
            $table->string('disk', 50)->default('local');
            $table->string('sha256', 64)->nullable();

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
            $table->index(['uuid'], 'idx_media_uuid');
            $table->index(['deleted_at'], 'idx_media_deleted_at');
            $table->index(['created_by_id'], 'idx_media_created_by_id');
            $table->index(['updated_by_id'], 'idx_media_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['extension'], 'idx_media_extension');
            $table->index(['mime_type'], 'idx_media_mime_type');
            $table->index(['disk'], 'idx_media_disk');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(MediaModel::TABLE);
    }
};
