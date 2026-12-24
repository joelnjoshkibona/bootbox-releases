<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * the audit of "View as". A session is tied to the admin's Sanctum token, so it
 * survives reloads and only that token is read-only. token_id is nulled (not cascaded) when the
 * token is revoked: the audit row stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impersonation_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable();
            $table->foreignId('admin_user_id')->constrained('users');
            $table->foreignId('token_id')->nullable()->constrained('personal_access_tokens')->nullOnDelete();
            $table->enum('mode', ['person', 'role']); // glossary: allow (as it was made; renamed by a later migration)
            $table->foreignId('viewed_user_id')->nullable()->constrained('users');
            $table->string('viewed_main_role', 20)->nullable();
            $table->foreignId('viewed_role_id')->nullable()->constrained('roles');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->string('reason', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id'], 'idx_impersonation_org');
            $table->index(['token_id', 'ended_at'], 'idx_impersonation_token_open');
            $table->index(['admin_user_id'], 'idx_impersonation_admin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_sessions');
    }
};
