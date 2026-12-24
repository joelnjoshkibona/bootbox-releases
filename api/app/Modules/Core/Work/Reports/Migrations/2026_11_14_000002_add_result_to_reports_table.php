<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** what a finished run made (its file name, format, rows and size), shown on its page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->json('result')->nullable()->after('media_id');
            $table->timestamp('finished_at')->nullable()->after('result');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn(['result', 'finished_at']);
        });
    }
};
