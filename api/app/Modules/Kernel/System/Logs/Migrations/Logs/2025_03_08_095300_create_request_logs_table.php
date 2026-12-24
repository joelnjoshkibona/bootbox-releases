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
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->create('request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id')->unique();
            $table->unsignedSmallInteger('event_sequence')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->longText('url');
            $table->string('route_name', 200)->nullable();
            $table->string('method');
            $table->json('headers');
            $table->json('payload')->nullable();
            $table->string('ip_address');
            $table->string('user_agent');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedSmallInteger('response_status');
            $table->text('response_body')->nullable();
            $table->unsignedInteger('duration');
            $table->timestamps();
            $table->index('request_id');
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->dropIfExists('request_logs');
    }
};
