<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A failed run can be retried once; the uuid of the run that retried it is kept on the failed one. */
return new class extends Migration
{
    protected function conn(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function up(): void
    {
        Schema::connection($this->conn())->table('queue_job_logs', function (Blueprint $table) {
            $table->string('retried_by_uuid', 36)->nullable()->after('uuid');
        });
    }

    public function down(): void
    {
        Schema::connection($this->conn())->table('queue_job_logs', function (Blueprint $table) {
            $table->dropColumn('retried_by_uuid');
        });
    }
};
