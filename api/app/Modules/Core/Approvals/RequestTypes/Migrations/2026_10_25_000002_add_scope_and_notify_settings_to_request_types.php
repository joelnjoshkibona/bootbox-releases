<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the workflow's notification defaults; scope says whether it applies everywhere (all) or follows the request's location. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_types', function (Blueprint $table) {
            $table->string('scope', 20)->default('all')->after('description');
            $table->json('notify_settings')->nullable()->after('threshold_amount');
        });
    }

    public function down(): void
    {
        Schema::table('request_types', function (Blueprint $table) {
            $table->dropColumn(['scope', 'notify_settings']);
        });
    }
};
