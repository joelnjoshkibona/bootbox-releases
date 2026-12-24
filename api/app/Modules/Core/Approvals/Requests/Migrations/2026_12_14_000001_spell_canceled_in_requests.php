<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* approval requests canceled before the American spelling keep it: their stored status is spelled canceled now */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('requests')->where('status', 'cancelled')->update(['status' => 'canceled']); // glossary: allow (the old stored value)
    }

    public function down(): void
    {
        DB::table('requests')->where('status', 'canceled')->update(['status' => 'cancelled']); // glossary: allow (the old stored value)
    }
};
