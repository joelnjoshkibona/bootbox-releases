<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->create('login_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ip_address');
            $table->string('country_code', 2)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->timestamps();
            $table->index('user_id');
            $table->index('country_code');
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->dropIfExists('login_history');
    }
};
