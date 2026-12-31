<?php

namespace App\Platform\Services\Tests;

use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Saves at the same moment never take more than there is.
 *
 * Six saves each take 8 of the 10 in stock, in six processes at once. A save validates first (plain reads), then
 * locks the item and adds up its movements. On MySQL's own default (REPEATABLE READ) the reads before the lock fix
 * what every later plain read sees, so each save still counts 10 after its turn came and all six go through. The main
 * connection reads what is committed, so one goes through and five are refused. Only MySQL can show this: SQLite
 * lets one writer in at a time.
 */
class SavesAtTheSameMomentTest extends TestCase
{
    private const SAVES = 6;

    public function test_six_saves_at_once_take_the_last_goods_only_once(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL and pcntl: scripts/test-mysql.sh.');
        }
        // the other processes see only what is committed, so this test works outside the test's transaction
        $this->createTestTable('probe_items', fn (Blueprint $t) => $t->id());
        $this->createTestTable('probe_moves', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('item_id');
            $t->integer('qty');
        });
        $level = DB::transactionLevel();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $item = DB::table('probe_items')->insertGetId([]);
        DB::table('probe_moves')->insert(['item_id' => $item, 'qty' => 10]);

        $results = tempnam(sys_get_temp_dir(), 'saves');
        DB::disconnect(); // each process opens its own connection
        $children = [];
        for ($i = 0; $i < self::SAVES; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $answer = (new TakesFromStock)->execute(['item_id' => $item, 'qty' => 8]);
                    file_put_contents($results, (($answer['status'] ?? false) ? 'taken' : 'refused')."\n", FILE_APPEND | LOCK_EX);
                } catch (\Throwable $e) {
                    file_put_contents($results, 'error: '.$e->getMessage()."\n", FILE_APPEND | LOCK_EX);
                }
                posix_kill(getmypid(), SIGKILL); // leave without this test's teardown
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        DB::reconnect();
        $left = (int) DB::table('probe_moves')->where('item_id', $item)->sum('qty');
        $answers = array_count_values(file($results, FILE_IGNORE_NEW_LINES));
        unlink($results);
        for ($i = 0; $i < $level; $i++) {
            DB::beginTransaction();
        }
        $this->beforeApplicationDestroyed(function () {
            Schema::dropIfExists('probe_moves');
            Schema::dropIfExists('probe_items');
        });

        $this->assertSame(['refused' => self::SAVES - 1, 'taken' => 1], array_merge(['refused' => 0, 'taken' => 0], $answers));
        $this->assertSame(2, $left);
    }
}

/** A save as a product's module writes one: validated, then the item locked, then what is left added up. */
class TakesFromStock extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['item_id' => 'required|integer|exists:probe_items,id', 'qty' => 'required|integer|min:1'];
    }

    protected function process(array $valid, array $params): array
    {
        usleep(300_000); // every save has validated before the first one finishes
        DB::table('probe_items')->where('id', $valid['item_id'])->lockForUpdate()->first();
        $left = (int) DB::table('probe_moves')->where('item_id', $valid['item_id'])->sum('qty');
        if ($left < $valid['qty']) {
            throw new ApplicationException("Only {$left} left.");
        }
        DB::table('probe_moves')->insert(['item_id' => $valid['item_id'], 'qty' => -$valid['qty']]);

        return ['status' => true];
    }
}
