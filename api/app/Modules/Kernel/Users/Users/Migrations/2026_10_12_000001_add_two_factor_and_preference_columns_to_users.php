<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TOTP second step (secret and recovery codes are stored encrypted by the model casts),
 * the last organization the user entered, and whether sign-in opens it directly. theme_preference
 * is the user's light/dark/system choice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->foreignId('last_organization_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->boolean('open_last_organization')->default(false);
            $table->enum('theme_preference', ['light', 'dark', 'system'])->default('system');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_organization_id');
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'open_last_organization',
                'theme_preference',
            ]);
        });
    }
};
