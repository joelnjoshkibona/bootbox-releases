<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The action log names a record by its key, a number or a uuid (a user's place in a location): both columns hold
 * either as text. MySQL refused a uuid in the number columns, and read back as a number a uuid named no record to undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('action_runs', fn (Blueprint $table) => $table->string('subject_id', 36)->change());
        Schema::table('action_run_effects', fn (Blueprint $table) => $table->string('model_id', 36)->change());
    }

    public function down(): void
    {
        Schema::table('action_runs', fn (Blueprint $table) => $table->unsignedBigInteger('subject_id')->change());
        Schema::table('action_run_effects', fn (Blueprint $table) => $table->unsignedBigInteger('model_id')->change());
    }
};
