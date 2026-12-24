<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('status');
            $table->string('cron_expression', 100)->nullable()->after('is_recurring');
            // Populated for BOTH one-time and recurring schedules so the
            // due-announcement dispatcher only ever needs one indexed column
            // to poll (see App\Modules\Core\Messages\Announcements\Services\ProcessDueAnnouncementsService).
            $table->timestamp('next_run_at')->nullable()->index()->after('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['is_recurring', 'cron_expression', 'next_run_at']);
        });
    }
};
