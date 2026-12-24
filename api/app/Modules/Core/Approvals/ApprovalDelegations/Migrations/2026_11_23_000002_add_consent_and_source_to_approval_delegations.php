<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * a delegation is asked (requested → accepted | declined, ended by either side; legacy "active" counts as
 * accepted, "revoked" reads as ended), may name its source (a leave) and end with it, and may let the delegate act as the
 * delegator (acting_as, off unless the product turns acting-as on).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->string('source_type', 190)->nullable()->after('reason');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->boolean('acting_as')->default(false)->after('source_id');
            $table->timestamp('answered_at')->nullable()->after('acting_as');
            $table->index(['source_type', 'source_id'], 'idx_approval_delegations_source');
        });
    }

    public function down(): void
    {
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->dropIndex('idx_approval_delegations_source');
            $table->dropColumn(['source_type', 'source_id', 'acting_as', 'answered_at']);
        });
    }
};
