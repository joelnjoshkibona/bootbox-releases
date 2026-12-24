<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last column mapping a user chose for a module's import, so a file with the same headers maps itself. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('organization_id')->nullable();
            $table->string('module', 100);
            $table->json('mapping');
            $table->timestamps();
            $table->unique(['user_id', 'organization_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_mappings');
    }
};
