<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * an activity entry names its record in an indexed column, so a record's history is found without reading every entry's
 * data; and the app's technical lines get a type of their own, so they can be archived while record changes stay.
 */
return new class extends Migration
{
    private function connection(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function up()
    {
        Schema::connection($this->connection())->table('activity_logs', function (Blueprint $table) {
            $table->string('record_id', 64)->nullable()->after('action');
            $table->index(['module', 'record_id', 'created_at'], 'idx_activity_logs_record');
            $table->index(['type', 'created_at'], 'idx_activity_logs_type_created');
        });

        $db = DB::connection($this->connection());

        // A technical line has no user, no organization and no old data, and its data says its level; a record change always has a user.
        $db->table('activity_logs')->where('type', 'SYS_LOG')->whereNull('user_id')->whereNull('organization_id')->whereNull('old_data')
            ->whereColumn('message', '!=', 'action')->where('new_data', 'like', '%"level":%')->update(['type' => 'APP_LOG']);

        $id = fn (string $column) => $db->getDriverName() === 'sqlite'
            ? "CASE WHEN json_valid({$column}) THEN json_extract({$column}, '$.id') END"
            : "NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.id')), 'null')";
        $db->table('activity_logs')->where('type', '!=', 'APP_LOG')
            ->update(['record_id' => DB::raw("SUBSTR(COALESCE({$id('new_data')}, {$id('old_data')}), 1, 64)")]);
    }

    public function down()
    {
        DB::connection($this->connection())->table('activity_logs')->where('type', 'APP_LOG')->update(['type' => 'SYS_LOG']);
        Schema::connection($this->connection())->table('activity_logs', function (Blueprint $table) {
            $table->dropIndex('idx_activity_logs_record');
            $table->dropIndex('idx_activity_logs_type_created');
            $table->dropColumn('record_id');
        });
    }
};
