<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * one row per run of a declared action on a record, and one per record it created, changed or deleted (in any
 * module), with the changed values from before. Written in the action's own transaction: a failed action leaves none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->nullable();
            $table->string('module', 80);
            $table->string('action', 80);
            $table->string('subject_type', 190);
            $table->unsignedBigInteger('subject_id');
            $table->string('status_before', 60)->nullable();
            $table->string('status_after', 60)->nullable();
            $table->foreignId('run_by_id')->nullable();
            $table->unsignedBigInteger('approval_request_id')->nullable();
            $table->unsignedBigInteger('reversed_by_run_id')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'action'], 'idx_action_runs_subject');
        });
        Schema::create('action_run_effects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('action_runs')->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->string('model_type', 190);
            $table->unsignedBigInteger('model_id');
            $table->string('op', 10); // created | updated | deleted | restored
            $table->json('before')->nullable();
            $table->unsignedInteger('after_version')->nullable();

            $table->index(['run_id', 'seq'], 'idx_action_run_effects_run');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_run_effects');
        Schema::dropIfExists('action_runs');
    }
};
