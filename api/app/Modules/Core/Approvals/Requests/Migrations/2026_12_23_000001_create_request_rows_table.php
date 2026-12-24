<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a request about many records covers: each record of the batch, or each row of the file, in order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->index();
            $table->uuid('record_uuid')->nullable()->index(); // a file's new row has none
            $table->string('label', 255);
            $table->string('note', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_rows');
    }
};
