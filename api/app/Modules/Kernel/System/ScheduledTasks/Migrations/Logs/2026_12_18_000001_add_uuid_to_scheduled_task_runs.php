<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** a run gets a uuid, as log entries have, so the archive can take it out and load it back by it. */
return new class extends Migration
{
    private function connection(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function up()
    {
        Schema::connection($this->connection())->table('scheduled_task_runs', function (Blueprint $table) {
            $table->uuid()->nullable()->after('id');
        });
        $db = DB::connection($this->connection());
        $db->table('scheduled_task_runs')->whereNull('uuid')->orderBy('id')->chunkById(1000, function ($runs) use ($db) {
            foreach ($runs as $run) {
                $db->table('scheduled_task_runs')->where('id', $run->id)->update(['uuid' => (string) Str::uuid()]);
            }
        });
        Schema::connection($this->connection())->table('scheduled_task_runs', function (Blueprint $table) {
            $table->unique('uuid', 'idx_str_uuid');
        });
    }

    public function down()
    {
        Schema::connection($this->connection())->table('scheduled_task_runs', function (Blueprint $table) {
            $table->dropUnique('idx_str_uuid');
            $table->dropColumn('uuid');
        });
    }
};
