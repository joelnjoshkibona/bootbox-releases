<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** what a key's Sanctum token cannot hold: its organization, its prefix and its limit. Revoking deletes both. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
            $table->unsignedBigInteger('organization_id'); // the root location
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('prefix', 16);
            $table->unsignedInteger('rate_limit')->default(60);
            $table->timestamps();
            $table->index(['organization_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
