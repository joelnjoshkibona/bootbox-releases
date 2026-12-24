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
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index(); // the root location
            $table->string('customer', 160);
            $table->unsignedBigInteger('quote_status_id')->index(); // the quote workflow
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->string('number', 30)->unique(); // made on create (QT-2026-0001)
            $table->decimal('subtotal', 14, 2)->default(0); // the server's figures, from the lines
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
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
        Schema::dropIfExists('quotes');
    }
};
