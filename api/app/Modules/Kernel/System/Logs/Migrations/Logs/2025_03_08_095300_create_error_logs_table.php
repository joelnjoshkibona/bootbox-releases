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
        Schema::connection(config('database.logs'))->create('error_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id');
            $table->unsignedSmallInteger('event_sequence')->nullable();
            $table->timestamp('occurred_at', 6)->nullable();
            $table->string('module');
            $table->string('action');
            $table->text('message');
            $table->text('stack_trace');
            $table->json('context')->nullable();
            $table->timestamps();
            $table->index(['module', 'action', 'request_id']);
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
        });
    }

    public function down()
    {
        Schema::connection(config('database.logs'))->dropIfExists('error_logs');
    }
};
