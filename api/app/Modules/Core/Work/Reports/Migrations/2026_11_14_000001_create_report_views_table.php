<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saved views: a report's filters, columns, pins, grouping, totals and chart, saved under a name by one user,
 * just for them or shared with the organization, with one default per user and report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable();
            $table->string('report_key', 100);
            $table->foreignId('user_id');
            $table->string('name', 80);
            $table->boolean('shared')->default(false);
            $table->boolean('is_default')->default(false);
            $table->json('state');

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['organization_id', 'report_key'], 'idx_report_views_report');
            $table->unique(['organization_id', 'report_key', 'user_id', 'name'], 'report_views_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_views');
    }
};
