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
        Schema::create('task_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index(); // the root location
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->unsignedBigInteger('task_id')->index(); // tasks.id
            $table->unique(['organization_id', 'task_id', 'title']); // no two records share these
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
        Schema::dropIfExists('task_notes');
    }
};
