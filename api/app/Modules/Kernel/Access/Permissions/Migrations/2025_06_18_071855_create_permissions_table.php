<?php

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(PermissionsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name')->unique();
            $table->string('title');
            $table->string('module');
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

            // Indexes
            // REQUIRED INDEXES
            $table->index(['uuid'], 'idx_permissions_uuid');
            $table->index(['deleted_at'], 'idx_permissions_deleted_at');
            $table->index(['created_by_id'], 'idx_permissions_created_by_id');
            $table->index(['updated_by_id'], 'idx_permissions_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['module'], 'idx_permissions_module');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(PermissionsModel::TABLE);
    }
};
