<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per sign-in that was emailed to the user: what the email said, and what its two links may undo (the session
 * it started and the trusted device it used or made). Only the sha256 of the link's token is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_in_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->unsignedBigInteger('access_token_id')->nullable();
            $table->unsignedBigInteger('trusted_device_id')->nullable();
            $table->boolean('trusted')->default(false);
            $table->string('ip', 45)->nullable();
            $table->string('place', 160)->nullable();
            $table->string('device_name', 120)->nullable();
            $table->timestamp('signed_in_at');
            $table->string('action', 20)->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['user_id'], 'idx_sia_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_alerts');
    }
};
