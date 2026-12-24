<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why an approved request's action was not run after all (the record was gone, or in use by then); null when it ran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', fn (Blueprint $table) => $table->text('not_run_reason')->nullable());
    }

    public function down(): void
    {
        Schema::table('requests', fn (Blueprint $table) => $table->dropColumn('not_run_reason'));
    }
};
