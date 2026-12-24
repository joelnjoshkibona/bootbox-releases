<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function conn(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function up(): void
    {
        // ── queue_job_types (registry) ──
        Schema::connection($this->conn())->create('queue_job_types', function (Blueprint $table) {
            $table->id();

            $table->string('key', 200)->unique();
            $table->string('label', 200);
            $table->string('job_class', 500);
            $table->string('module', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_dispatchable')->default(false);
            $table->string('default_queue', 100)->default('default');
            $table->unsignedSmallInteger('channel_priority')->default(5);
            $table->unsignedSmallInteger('default_priority')->default(5);
            $table->unsignedSmallInteger('max_retries')->default(3);
            $table->unsignedInteger('retry_backoff_seconds')->default(60);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['key'], 'idx_qjt_key');
            $table->index(['module'], 'idx_qjt_module');
            $table->index(['is_active'], 'idx_qjt_is_active');
        });

        // ── queue_job_runs (execution log) ──
        // channel_priority is denormalized here so dispatch ORDER BY no longer
        // requires a JOIN to queue_job_types — eliminates the cross-join sort buffer.
        Schema::connection($this->conn())->create('queue_job_runs', function (Blueprint $table) {
            $table->id();

            $table->string('queue', 100)->default('default');
            $table->unsignedBigInteger('queue_job_type_id')->nullable();
            $table->string('channel', 100)->default('default');
            $table->unsignedSmallInteger('channel_priority')->default(5);
            $table->unsignedSmallInteger('priority')->default(5);
            $table->string('status', 20)->default('PENDING');
            $table->json('payload')->nullable();
            $table->json('dispatch_data')->nullable();
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->text('error_trace')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);

            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->unsignedBigInteger('dispatched_by_id')->nullable();
            $table->string('request_id', 100)->nullable();
            $table->unsignedSmallInteger('event_sequence')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->string('reference_id', 200)->nullable();
            $table->string('reference_type', 200)->nullable();

            // Laravel queue engine columns (Unix timestamps, matching jobs table convention)
            $table->unsignedInteger('available_at')->nullable();
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('created_at')->nullable();
            $table->unsignedInteger('updated_at')->nullable();
            $table->string('uuid', 36)->unique()->nullable();

            // Indexes
            $table->index(['queue_job_type_id'], 'idx_qjr_type_id');
            $table->index(['status'], 'idx_qjr_status');
            $table->index(['dispatched_by_id'], 'idx_qjr_dispatched_by');
            $table->index(['request_id'], 'idx_qjr_request_id');
            $table->index(['reference_type', 'reference_id'], 'idx_qjr_reference');
            $table->index(['queued_at'], 'idx_qjr_queued_at');
            $table->index(['created_at'], 'idx_qjr_created_at');

            // Covering dispatch-order index: MySQL walks it already sorted and stops
            // at row 1 — no sort buffer needed regardless of table size.
            $table->index(
                ['status', 'channel_priority', 'priority', 'id'],
                'queue_job_runs_dispatch_order'
            );

            // Covering poller index for the WHERE clause (status + available_at filter).
            $table->index(
                ['status', 'channel_priority', 'available_at'],
                'queue_job_runs_poller'
            );

            // Covering index for dashboard queries that filter by job type.
            $table->index(
                ['queue_job_type_id', 'status'],
                'queue_job_runs_type_status'
            );
        });

        // ── queue_job_logs (archive of completed/failed runs) ──
        Schema::connection($this->conn())->create('queue_job_logs', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('queue', 100)->default('default');
            $table->unsignedBigInteger('queue_job_type_id')->nullable();
            $table->string('channel', 100)->default('default');
            $table->unsignedSmallInteger('priority')->default(5);
            $table->unsignedSmallInteger('channel_priority')->default(5);
            $table->string('status', 20)->default('PENDING');
            $table->json('payload')->nullable();
            $table->json('dispatch_data')->nullable();
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->text('error_trace')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);

            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->unsignedBigInteger('dispatched_by_id')->nullable();
            $table->string('request_id', 100)->nullable();
            $table->unsignedSmallInteger('event_sequence')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->string('reference_id', 200)->nullable();
            $table->string('reference_type', 200)->nullable();

            // Laravel queue engine columns (Unix timestamps)
            $table->unsignedInteger('available_at')->nullable();
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('created_at')->nullable();
            $table->unsignedInteger('updated_at')->nullable();
            $table->string('uuid', 36)->nullable();

            // History-optimized indexes
            $table->index(['status', 'queue_job_type_id'], 'idx_qjl_status_type');
            $table->index(['queue_job_type_id', 'created_at'], 'idx_qjl_type_timeline');
            $table->index(['reference_type', 'reference_id'], 'idx_qjl_reference');
            $table->index(['dispatched_by_id', 'created_at'], 'idx_qjl_dispatcher');
            $table->index(['status', 'created_at'], 'idx_qjl_status_date');
            $table->unique('uuid', 'idx_qjl_uuid');
            $table->index('request_id', 'idx_qjl_request');
        });
    }

    public function down(): void
    {
        Schema::connection($this->conn())->dropIfExists('queue_job_logs');
        Schema::connection($this->conn())->dropIfExists('queue_job_runs');
        Schema::connection($this->conn())->dropIfExists('queue_job_types');
    }
};
