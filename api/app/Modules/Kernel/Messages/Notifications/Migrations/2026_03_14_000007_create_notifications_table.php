<?php

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(NotificationsModel::TABLE, function (Blueprint $table) {
            $table->id();

            // Recipient (nullable — direct dispatch may have no user account)
            $table->unsignedBigInteger('recipient_user_id')->nullable();
            $table->string('recipient_email', 150)->nullable();

            // Action-driven path (nullable — direct dispatch records skip the action pipeline)
            $table->unsignedBigInteger('notification_action_id')->nullable();

            // Direct dispatch path
            $table->string('template_code', 100)->nullable();
            $table->string('channel', 20)->nullable();

            // Location / polymorphic source (e.g. Order, Payslip, ScheduledReportRun)
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('source_type', 100)->nullable();
            $table->bigInteger('source_id')->nullable();

            // Rendered content
            $table->string('subject', 255)->nullable();
            $table->longText('body_html')->nullable();
            $table->longText('body_text')->nullable();
            $table->longText('attachments_json')->nullable();

            // Raw placeholder data (action-driven path)
            $table->json('data')->nullable();

            // User-facing status FK (PENDING / SENT / FAILED / READ)
            $table->unsignedBigInteger('status_id')->nullable();

            // Queue-level status string (queued / sending / sent / failed / bounced)
            $table->string('dispatch_status', 20)->default('queued');
            $table->text('error_message')->nullable();

            // Timing
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('bounced_at')->nullable();

            // Attempt tracking
            $table->unsignedSmallInteger('attempt_count')->default(0);

            // Audit
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Standard indexes
            $table->index(['uuid'], 'idx_notifications_uuid');
            $table->index(['deleted_at'], 'idx_notifications_deleted_at');
            $table->index(['created_by_id'], 'idx_notifications_created_by_id');
            $table->index(['updated_by_id'], 'idx_notifications_updated_by_id');

            // Business indexes
            $table->index(['recipient_user_id'], 'idx_notifications_recipient_user_id');
            $table->index(['notification_action_id'], 'idx_notifications_action_id');
            $table->index(['status_id'], 'idx_notifications_status_id');
            $table->index(['location_id'], 'idx_notifications_location_id');
            $table->index(['channel'], 'idx_notifications_channel');
            $table->index(['dispatch_status'], 'idx_notifications_dispatch_status');
            $table->index(['dispatch_status', 'queued_at'], 'idx_notifications_dispatch_queue');
            $table->index(['source_type', 'source_id'], 'idx_notifications_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(NotificationsModel::TABLE);
    }
};
