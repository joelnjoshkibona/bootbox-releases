<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* An approval workflow never had an amount to compare: no action passes one, so the threshold could not apply. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_types', function (Blueprint $table) {
            $table->dropColumn('threshold_amount');
        });
    }

    public function down(): void
    {
        Schema::table('request_types', function (Blueprint $table) {
            $table->decimal('threshold_amount', 15, 2)->nullable();
        });
    }
};
