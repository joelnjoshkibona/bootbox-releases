<?php

namespace App\Modules\Kernel\System\Queue\Tests;

use App\Modules\Kernel\System\Queue\Driver\PriorityDatabaseQueue;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The priority queue archives a finished job into queue_job_logs with the id it had in queue_job_runs, and
 * QueueHistoryListener also writes there with ids the table picks, so an id can already be taken. The archive used to
 * fail on the duplicate key (logged as an error, the finished job left in the live table); now the log gets a new id.
 */
class QueueArchiveIdCollisionTest extends TestCase
{
    private function conn(): Connection
    {
        return DB::connection('logs_'.env('DB_DRIVER', 'sqlite'));
    }

    private function row(int $id, string $uuid, string $status): array
    {
        return ['id' => $id, 'queue' => 'default', 'channel' => 'default', 'status' => $status, 'attempts' => 1, 'uuid' => $uuid, 'created_at' => time(), 'updated_at' => time()];
    }

    public function test_an_id_already_in_the_logs_does_not_lose_or_block_the_archive(): void
    {
        $this->conn()->table('queue_job_logs')->insert($this->row(9001, 'taken-by-listener', 'COMPLETED'));
        $this->conn()->table('queue_job_runs')->insert($this->row(9001, 'live-job', 'COMPLETED'));

        /** @var PriorityDatabaseQueue $queue */
        $queue = Queue::connection('priority-database');
        $queue->archiveToLogs(9001);

        $this->assertSame(0, $this->conn()->table('queue_job_runs')->where('uuid', 'live-job')->count(), 'the live row is removed');
        $this->assertSame(1, $this->conn()->table('queue_job_logs')->where('uuid', 'taken-by-listener')->count(), 'the other log is untouched');
        $this->assertSame(1, $this->conn()->table('queue_job_logs')->where('uuid', 'live-job')->count(), 'the finished job is logged under a new id');
    }

    public function test_a_free_id_is_kept(): void
    {
        $this->conn()->table('queue_job_runs')->insert($this->row(9002, 'plain-job', 'COMPLETED'));

        Queue::connection('priority-database')->archiveToLogs(9002);

        $this->assertSame(9002, (int) $this->conn()->table('queue_job_logs')->where('uuid', 'plain-job')->value('id'));
    }
}
