<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The sidebar's "Alerts & reminders" opened a page that was never built ("Coming soon"); the module no longer declares
 * it. The menu seed adds entries and never removes them, so an install that already has the row loses it here, unless
 * a user changed it in Menu Management (then it is theirs).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')
            ->where('module_route', 'module:NotificationActions:alerts')
            ->where('updated_by_id', 1)
            ->delete();
    }

    public function down(): void
    {
        // the next seed would add it back only if the module declared it again
    }
};
