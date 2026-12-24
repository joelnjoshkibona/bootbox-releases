<?php

namespace App\Modules\Core\Work\Reports\Tests;

use Illuminate\Support\Facades\DB;

/** A run stored with the old spelling of canceled reads canceled after the migration, and back. */
class SpellCanceledMigrationTest extends ReportsTestCase
{
    public function test_a_stored_status_is_respelled_both_ways(): void
    {
        $run = $this->createReportFixture();
        DB::table('reports')->where('id', $run->id)->update(['status' => 'cancelled']); // glossary: allow (the old stored value)
        $migration = require base_path('app/Modules/Core/Work/Reports/Migrations/2026_12_14_000001_spell_canceled_in_reports.php');

        $migration->up();
        $this->assertSame('canceled', DB::table('reports')->where('id', $run->id)->value('status'));

        $migration->down();
        $this->assertSame('cancelled', DB::table('reports')->where('id', $run->id)->value('status')); // glossary: allow (the old stored value)
    }
}
