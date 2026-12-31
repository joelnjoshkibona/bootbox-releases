<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleted records kept aside: a copy of a record, and of the rows that went with it, of a module whose own table
 * cannot carry a deleted mark. The record itself is really deleted; this row is what the trash lists and restores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trash_kept', function (Blueprint $table) {
            $table->id();
            $table->string('module');
            $table->string('model');
            $table->string('record_table');
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('uuid');
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->string('label');
            $table->json('record');
            $table->json('rows'); // what went with it: table => rows
            $table->timestamp('deleted_at')->index();
            $table->unique(['module', 'uuid']);
            $table->index(['module', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trash_kept');
    }
};
