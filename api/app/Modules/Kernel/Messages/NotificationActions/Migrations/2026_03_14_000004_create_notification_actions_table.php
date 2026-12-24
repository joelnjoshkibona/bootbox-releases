<?php

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(NotificationActionsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->string('action_key', 200)->unique();
            $table->string('label', 200);
            $table->string('module', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_subscribable')->default(false);

            // Audit fields
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Standard indexes
            $table->index(['uuid'], 'idx_notification_actions_uuid');
            $table->index(['deleted_at'], 'idx_notification_actions_deleted_at');
            $table->index(['created_by_id'], 'idx_notification_actions_created_by_id');
            $table->index(['updated_by_id'], 'idx_notification_actions_updated_by_id');

            // Business field indexes
            $table->index(['action_key'], 'idx_notification_actions_action_key');
            $table->index(['module'], 'idx_notification_actions_module');
            $table->index(['is_active'], 'idx_notification_actions_is_active');
            $table->index(['is_subscribable'], 'idx_notification_actions_is_subscribable');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(NotificationActionsModel::TABLE);
    }
};
