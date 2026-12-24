<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
            $table->string('type', 30)->index();
            $table->json('params')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('media_id')->nullable()->index();
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('requested_by_id')->index();
            $table->unsignedBigInteger('created_by_id')->nullable()->index();
            $table->unsignedBigInteger('updated_by_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
