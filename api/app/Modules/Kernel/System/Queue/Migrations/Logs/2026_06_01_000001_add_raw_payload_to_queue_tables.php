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
        // Stores the full serialized Redis job payload so failed jobs can be
        // re-dispatched without losing the original constructor arguments.
        Schema::connection($this->conn())->table('queue_job_runs', function (Blueprint $table) {
            $table->longText('raw_payload')->nullable()->after('error_trace');
        });

        Schema::connection($this->conn())->table('queue_job_logs', function (Blueprint $table) {
            $table->longText('raw_payload')->nullable()->after('error_trace');
        });
    }

    public function down(): void
    {
        Schema::connection($this->conn())->table('queue_job_runs', function (Blueprint $table) {
            $table->dropColumn('raw_payload');
        });

        Schema::connection($this->conn())->table('queue_job_logs', function (Blueprint $table) {
            $table->dropColumn('raw_payload');
        });
    }
};
