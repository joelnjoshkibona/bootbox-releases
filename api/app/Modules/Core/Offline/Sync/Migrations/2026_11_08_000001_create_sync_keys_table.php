<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** every change a phone sent, by its key, with the answer it got: a resend gets the same answer and does nothing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->unsignedBigInteger('user_id');
            $table->json('result');
            $table->timestamp('created_at')->useCurrent()->index();
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_keys');
    }
};
