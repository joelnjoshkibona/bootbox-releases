<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the Owner completed a short step. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_approvals', function (Blueprint $table) {
            $table->boolean('is_owner_override')->default(false)->after('acted_at');
        });
    }

    public function down(): void
    {
        Schema::table('request_approvals', function (Blueprint $table) {
            $table->dropColumn('is_owner_override');
        });
    }
};
