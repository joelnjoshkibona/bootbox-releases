<?php

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(UsersModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->nullable()->unique();
            $table->string('phone')->nullable()->unique();
            $table->string('password');
            $table->timestamp('password_set_at')->nullable();
            $table->foreignId('status_id')->default(1);
            $table->dateTime('last_logged_in_at')->nullable();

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
            $table->index(['uuid'], 'idx_users_uuid');
            $table->index(['deleted_at'], 'idx_users_deleted_at');
            $table->index(['created_by_id'], 'idx_users_created_by_id');
            $table->index(['updated_by_id'], 'idx_users_updated_by_id');

            // BUSINESS FIELD INDEXES
            $table->index(['name'], 'idx_users_name');
            $table->index(['status_id'], 'idx_users_status_id');
            $table->index(['last_logged_in_at'], 'idx_users_last_logged_in_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(UsersModel::TABLE);
    }
};
