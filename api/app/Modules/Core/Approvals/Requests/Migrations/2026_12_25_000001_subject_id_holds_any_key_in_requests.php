<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A request's subject may be a record whose key is a uuid (a user's place in a location), not only a number: the
 * column holds either as text. MySQL refused a uuid in the number column ("Data truncated"), so asking to remove a
 * user from a location failed there; SQLite stored it anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', fn (Blueprint $table) => $table->string('subject_id', 36)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('requests', fn (Blueprint $table) => $table->unsignedBigInteger('subject_id')->nullable()->change());
    }
};
