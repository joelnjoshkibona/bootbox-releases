<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** one row per archive file: the entries of one log in one month, moved out of the database (logs:archive). */
return new class extends Migration
{
    private function connection(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function up()
    {
        Schema::connection($this->connection())->create('log_archives', function (Blueprint $table) {
            $table->id();
            $table->string('log', 20)->comment('requests|sign_ins|errors|app');
            $table->string('month', 7)->comment('YYYY-MM');
            $table->string('disk', 40);
            $table->string('path');
            $table->unsignedBigInteger('rows');
            $table->unsignedBigInteger('bytes');
            $table->string('sha256', 64);
            $table->timestamp('restored_at')->nullable()->comment('loaded back into the database; it goes out again 30 days later');
            $table->timestamps();
            $table->index(['log', 'month']);
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
        });

        // a month is found by its time
        foreach (['request_logs', 'error_logs', 'login_history'] as $log) {
            Schema::connection($this->connection())->table($log, fn (Blueprint $table) => $table->index('created_at', "idx_{$log}_created"));
        }
    }

    public function down()
    {
        foreach (['request_logs', 'error_logs', 'login_history'] as $log) {
            Schema::connection($this->connection())->table($log, fn (Blueprint $table) => $table->dropIndex("idx_{$log}_created"));
        }
        Schema::connection($this->connection())->dropIfExists('log_archives');
    }
};
