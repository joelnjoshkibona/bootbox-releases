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
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index(); // the root location
            $table->unsignedBigInteger('location_id')->index(); // the location the row belongs to
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('task_status_id')->index(); // the task workflow
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable()->index(); // users.id
            $table->unsignedBigInteger('photo_media_id')->nullable()->index(); // media.id (sent and read as the media uuid)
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
        Schema::dropIfExists('tasks');
    }
};
