<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the dashboard's recent activity is per organization. NULL = platform-level entries. */
return new class extends Migration
{
    public function up()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_id')->nullable()->after('user_id');
            $table->index(['organization_id', 'created_at'], 'idx_activity_logs_org_created');
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('activity_logs', function (Blueprint $table) {
            $table->dropIndex('idx_activity_logs_org_created');
            $table->dropColumn('organization_id');
        });
    }
};
