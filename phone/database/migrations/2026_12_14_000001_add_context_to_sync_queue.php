<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* a create made in a form opened with settings keeps them (lock, hide), so the server checks them when it arrives */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_queue', function (Blueprint $t) {
            $t->json('context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sync_queue', function (Blueprint $t) {
            $t->dropColumn('context');
        });
    }
};
