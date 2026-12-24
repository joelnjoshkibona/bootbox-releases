<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** a change made acting as someone records whom, not only in words. */
return new class extends Migration
{
    public function up()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('on_behalf_of_user_id')->nullable()->after('user_id');
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('on_behalf_of_user_id');
        });
    }
};
