<?php

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(NotificationMappingsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Business fields
            $table->unsignedBigInteger('notification_action_id');
            $table->string('mailable_class');
            $table->string('channel');
            $table->boolean('is_active')->default(true);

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
            $table->index(['uuid'], 'idx_notification_mappings_uuid');
            $table->index(['deleted_at'], 'idx_notification_mappings_deleted_at');
            $table->index(['created_by_id'], 'idx_notification_mappings_created_by_id');
            $table->index(['updated_by_id'], 'idx_notification_mappings_updated_by_id');

            // Business field indexes
            $table->index(['notification_action_id'], 'idx_notification_mappings_action_id');
            $table->index(['channel'], 'idx_notification_mappings_channel');
            $table->index(['is_active'], 'idx_notification_mappings_is_active');

            // Unique constraint: one mailable per action per channel
            $table->unique(
                ['notification_action_id', 'channel'],
                'uq_notification_mapping_action_channel'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists(NotificationMappingsModel::TABLE);
    }
};
