<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * where this phone was, kept only on the phone until the user deletes it (never sent, never in a backup).
 * - trail_fixes: each position the recording kept (kept for the map; before the map, the recording turned them into
 *   stops and threw them away). `t` is epoch milliseconds; a fix read twice (a run that saved but could not trim) is kept once.
 * - trail_stops: where the user stayed a while, worked out from the fixes in the same transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trail_fixes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('t');
            $t->double('lat');
            $t->double('lng');
            $t->float('accuracy')->nullable();
            $t->string('provider', 16)->nullable();
            $t->unique(['t', 'provider']);
            $t->index('t');
        });
        Schema::create('trail_stops', function (Blueprint $t) {
            $t->id();
            $t->double('lat');
            $t->double('lng');
            $t->unsignedBigInteger('arrived_at');
            $t->unsignedBigInteger('left_at');
            $t->unsignedInteger('fixes');
            $t->index('arrived_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trail_stops');
        Schema::dropIfExists('trail_fixes');
    }
};
