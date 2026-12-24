<?php

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(RolesModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->string('role_type')->default('custom');
            $table->foreignId('status_id')->default(1);
            $table->json('permissions')->nullable();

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
            $table->index(['uuid'], 'idx_roles_uuid');
            $table->index(['deleted_at'], 'idx_roles_deleted_at');
            $table->index(['created_by_id'], 'idx_roles_created_by_id');
            $table->index(['updated_by_id'], 'idx_roles_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['role_type'], 'idx_roles_role_type');
            $table->index(['status_id'], 'idx_roles_status_id');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists(RolesModel::TABLE);
    }
};
