<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* View as another user is the mode "user" (the kit's word): the column takes it, and earlier sessions follow */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('impersonation_sessions', fn (Blueprint $table) => $table->string('mode', 10)->change());
        DB::table('impersonation_sessions')->where('mode', 'person')->update(['mode' => 'user']); // glossary: allow (the old stored value)
        Schema::table('impersonation_sessions', fn (Blueprint $table) => $table->enum('mode', ['user', 'role'])->change());
    }

    public function down(): void
    {
        Schema::table('impersonation_sessions', fn (Blueprint $table) => $table->string('mode', 10)->change());
        DB::table('impersonation_sessions')->where('mode', 'user')->update(['mode' => 'person']); // glossary: allow (the old stored value)
        Schema::table('impersonation_sessions', fn (Blueprint $table) => $table->enum('mode', ['person', 'role'])->change()); // glossary: allow (the old stored value)
    }
};
