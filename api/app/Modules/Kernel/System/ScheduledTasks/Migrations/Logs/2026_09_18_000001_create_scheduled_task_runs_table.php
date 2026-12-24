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
        // One table, not Queue's run+log split -- scheduled tasks fire once a
        // minute and finish in seconds, so there is no long "in-flight" state
        // worth a separate live table (see docs/module-patterns.md).
        Schema::connection($this->conn())->create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();

            $table->string('task_key', 200);
            $table->string('task_type', 20)->default('command');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('cron_expression', 100)->nullable();
            $table->string('status', 20)->default('running');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('output')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamps();

            $table->index(['task_key', 'created_at'], 'idx_str_task_timeline');
            $table->index(['status'], 'idx_str_status');
        });
    }

    public function down(): void
    {
        Schema::connection($this->conn())->dropIfExists('scheduled_task_runs');
    }
};
