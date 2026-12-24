<?php

namespace Tests\Feature\Local;

use App\Local\PendingMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * An app closed during its first start, or the first start after an update, is marked as unpacked but has no tables, or
 * not the new ones. The next start makes them, and keeps what the phone already holds.
 */
class PendingMigrationsTest extends TestCase
{
    public function test_a_start_cut_short_is_finished_by_the_next_one(): void
    {
        Schema::dropAllTables();
        $this->assertTrue(PendingMigrations::run());
        $this->assertTrue(Schema::hasTable('local_records'));
        $this->assertFalse(PendingMigrations::run(), 'nothing is left to do');

        // an update cut short: its last migration was never run
        DB::table('local_meta')->insert(['key' => 'tasks.new', 'value' => '{"title":"Sweep the yard"}']);
        Schema::table('sync_queue', fn ($table) => $table->dropColumn('context'));
        DB::table('migrations')->where('migration', '2026_12_14_000001_add_context_to_sync_queue')->delete();
        $this->assertTrue(PendingMigrations::run());
        $this->assertTrue(Schema::hasColumn('sync_queue', 'context'));
        $this->assertSame(1, DB::table('local_meta')->where('key', 'tasks.new')->count());
    }
}
