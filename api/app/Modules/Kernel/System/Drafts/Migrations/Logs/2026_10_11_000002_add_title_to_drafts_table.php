<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * a draft carries a short title (e.g. the record's name as typed so far), so the draft
 * pickers and My drafts read "Arusha Branch" instead of only the module name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drafts', function (Blueprint $table) {
            $table->string('title', 255)->nullable()->after('record_key');
        });
    }

    public function down(): void
    {
        Schema::table('drafts', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
