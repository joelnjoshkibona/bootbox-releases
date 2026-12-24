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
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
            $table->string('title');
            $table->json('template_data')->nullable();
            $table->unsignedBigInteger('csv_media_id')->nullable()->index();
            $table->unsignedBigInteger('csv_skipped_media_id')->nullable()->index();
            $table->unsignedInteger('csv_total_rows')->nullable();
            $table->unsignedInteger('csv_skipped_count')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body_html')->nullable();
            $table->text('body_text')->nullable();
            $table->json('recipients');
            $table->json('channels')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable()->index();
            $table->unsignedBigInteger('updated_by_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
