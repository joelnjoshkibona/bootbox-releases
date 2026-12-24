<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use Illuminate\Support\Facades\DB;

/** A request stored with the old spelling of canceled reads canceled after the migration, and back. */
class SpellCanceledMigrationTest extends RequestsTestCase
{
    public function test_a_stored_status_is_respelled_both_ways(): void
    {
        $request = $this->createRequestFixture();
        DB::table('requests')->where('id', $request->id)->update(['status' => 'cancelled']); // glossary: allow (the old stored value)
        $migration = require base_path('app/Modules/Core/Approvals/Requests/Migrations/2026_12_14_000001_spell_canceled_in_requests.php');

        $migration->up();
        $this->assertSame(RequestsModel::STATUS_CANCELED, DB::table('requests')->where('id', $request->id)->value('status'));

        $migration->down();
        $this->assertSame('cancelled', DB::table('requests')->where('id', $request->id)->value('status')); // glossary: allow (the old stored value)
    }
}
