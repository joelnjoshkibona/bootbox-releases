<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The language the user chose (one of the product's languages), or none: then their browser's, else the organization's. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'language')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('language', 10)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'language')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('language'));
        }
    }
};
