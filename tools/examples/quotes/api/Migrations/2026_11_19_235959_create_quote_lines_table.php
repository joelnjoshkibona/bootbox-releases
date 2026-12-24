<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the quotes' lines, after the quotes table. Generated: rewritten every run. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('quote_id')->index();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('item_id')->index(); // products
            $table->decimal('qty', 12, 3);
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('disc', 5, 2)->default(0);
            $table->decimal('vat', 5, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_lines');
    }
};
