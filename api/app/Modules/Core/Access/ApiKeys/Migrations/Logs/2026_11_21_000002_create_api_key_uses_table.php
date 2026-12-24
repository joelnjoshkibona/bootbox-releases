<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** every call made with a key, with the status its caller received; kept 30 days (api-keys:prune). */
return new class extends Migration
{
    public function up(): void
    {
        // the logs connection: no FK to the main database's api_keys (the same as drafts and activity)
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->create('api_key_uses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('api_key_id')->index();
            $table->unsignedBigInteger('organization_id')->index();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->dropIfExists('api_key_uses');
    }
};
