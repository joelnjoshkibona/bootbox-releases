<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** a sign-in records how: password, or a sign-in method such as google. Older rows were all by password. */
return new class extends Migration
{
    public function up()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('login_history', function (Blueprint $table) {
            $table->string('method', 40)->nullable()->after('user_agent');
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('login_history', function (Blueprint $table) {
            $table->dropColumn('method');
        });
    }
};
