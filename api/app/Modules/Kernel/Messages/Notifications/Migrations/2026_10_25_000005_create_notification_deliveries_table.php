<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approval notifications and quiet hours (CORE_ERD NOTIFICATION_DELIVERIES): one row per recipient x channel x event of an approval request, sent,
 * skipped (with the reason) or held for quiet hours (release_at). The request's Notifications tab reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable();
            $table->foreignId('user_id');
            $table->string('notifiable_type', 100);
            $table->unsignedBigInteger('notifiable_id');
            $table->integer('step_no')->nullable();
            $table->string('event', 20);
            $table->string('channel', 20);
            $table->string('status', 20);
            $table->string('skip_reason', 30)->nullable();
            $table->dateTime('release_at')->nullable();
            $table->string('provider_ref', 191)->nullable();
            $table->text('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->string('batch', 40)->nullable();

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['organization_id', 'notifiable_type', 'notifiable_id'], 'idx_notification_deliveries_notifiable');
            $table->index(['status', 'release_at'], 'idx_notification_deliveries_held');
            $table->index(['user_id'], 'idx_notification_deliveries_user_id');
        });

        Schema::create('user_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable();
            $table->foreignId('user_id');
            $table->string('category', 40)->default('approvals');
            $table->string('channel', 20);
            $table->boolean('enabled')->default(true);

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->unique(['organization_id', 'user_id', 'category', 'channel'], 'user_notification_preferences_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('notification_deliveries');
    }
};
