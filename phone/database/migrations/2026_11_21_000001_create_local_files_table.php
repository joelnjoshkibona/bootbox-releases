<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** files the phone keeps for a record's media column (a photo taken offline, or every file with no server). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_files', function (Blueprint $t) {
            $t->string('id', 26)->primary(); // the ULID in `local:<id>`
            $t->string('name');
            $t->string('mime', 120);
            $t->unsignedInteger('size');
            $t->timestamp('created_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_files');
    }
};
