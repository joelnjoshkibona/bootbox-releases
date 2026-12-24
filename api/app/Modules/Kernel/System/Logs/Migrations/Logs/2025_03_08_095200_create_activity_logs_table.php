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
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id');
            $table->unsignedSmallInteger('event_sequence')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->string('module');
            $table->string('action');
            $table->string('type')->comment('SYS_LOG|DEBUG|INFO');
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->text('message');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->index(['module', 'action', 'request_id']);
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->dropIfExists('activity_logs');
    }
};
