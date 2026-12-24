<?php

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(NotificationSubscriptionsModel::TABLE, function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('notification_action_id');
            $table->string('subscriber_type', 20);
            $table->unsignedBigInteger('subscriber_id');
            // Nullable: a null location_id means the subscription is
            // location-agnostic / org-wide (see README "Subscription scope").
            // CreateService validates this field as "nullable" and the
            // documented create payload passes location_id: null — the
            // column must accept NULL to match, otherwise every create
            // request that omits a location fails with a NOT NULL
            // constraint violation at the database layer.
            $table->unsignedBigInteger('location_id')->nullable();
            $table->json('channels')->nullable()->comment('Preferred channels e.g. ["email","inapp"]. Null = all active mappings.');
            $table->boolean('is_active')->default(true);

            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_notification_subscriptions_uuid');
            $table->index(['deleted_at'], 'idx_notification_subscriptions_deleted_at');
            $table->index(['created_by_id'], 'idx_notification_subscriptions_created_by_id');
            $table->index(['updated_by_id'], 'idx_notification_subscriptions_updated_by_id');
            $table->index(['notification_action_id'], 'idx_notification_subscriptions_action_id');
            $table->index(['subscriber_type', 'subscriber_id'], 'idx_notification_subscriptions_subscriber');
            $table->index(['location_id'], 'idx_notification_subscriptions_location_id');
            $table->index(['is_active'], 'idx_notification_subscriptions_is_active');

            // One subscription per subscriber per action
            $table->unique(
                ['notification_action_id', 'subscriber_type', 'subscriber_id'],
                'uq_notification_subscription_action_subscriber'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(NotificationSubscriptionsModel::TABLE);
    }
};
