<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A column on a platform table, from the product's own module: the platform's users table gains a badge number.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('badge_number', 10)->nullable()->unique();
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->string('gate_code', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('badge_number'));
        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('gate_code'));
    }
};
