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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index(); // the root location
            $table->string('name', 160);
            $table->string('sku', 40)->nullable();
            $table->decimal('price', 12, 2);
            $table->unique(['organization_id', 'name']);
            $table->unsignedInteger('version')->default(1); // a phone editing an older version gets a conflict
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->timestamps(6); // microseconds: the sync feed orders by updated_at
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
