<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\LogArchivesModel;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobLogsModel;
use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Support\AppLog;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Logs are archived, never deleted. Requests, sign-ins, errors and the app's technical lines move to one compressed file
 * per log and month, and so do finished background jobs and scheduled task runs, (a JSON object per line, every column) once the whole month is over 90 days old. Who changed what
 * (record changes, access changes, view-as sessions) is never touched: a record's history reads it.
 *
 * An entry leaves the database only after it was read back from its file, so a full disk, a lost connection to the storage
 * or a stopped run leaves entries where they are, and the next run finishes the work.
 */
class LogArchiveService
{
    public const AFTER_DAYS = 90;

    public const RESTORED_DAYS = 30;

    public const LOGS = ['requests', 'sign_ins', 'errors', 'app', 'jobs', 'scheduled'];

    private const CHUNK = 500;

    /** @return array{files: int, rows: int, failed: int} */
    public function archiveDue(): array
    {
        $done = ['files' => 0, 'rows' => 0, 'failed' => 0];
        $cutoff = now()->subDays(self::AFTER_DAYS)->startOfMonth();

        foreach (self::LOGS as $log) {
            $oldest = $this->entries($log)->where('created_at', '<', $this->at($log, $cutoff))->min('created_at');
            if ($oldest === null) {
                continue;
            }
            $oldest = is_numeric($oldest) ? Carbon::createFromTimestamp((int) $oldest, config('app.timezone')) : Carbon::parse($oldest);
            for ($month = $oldest->copy()->startOfMonth(); $month->lt($cutoff); $month = $month->copy()->addMonth()) {
                try {
                    $rows = $this->archiveMonth($log, $month);
                    $done['files'] += $rows > 0 ? 1 : 0;
                    $done['rows'] += $rows;
                } catch (\Throwable $e) {
                    report($e);
                    $done['failed']++;
                    AppLog::error('Logs', 'archive.failed', 'A month of a log could not be archived; its entries stay in the database', ['log' => $log, 'month' => (int) $month->format('Ym'), ...AppLog::reason($e)]);
                }
            }
        }

        return $done;
    }

    /**
     * Loads a month back into the database, where the Logs pages and the reports show it, for 30 days; the files stay.
     *
     * @return int entries put back (0: they were there already)
     */
    public function restore(string $month, ?string $log = null): int
    {
        $rows = 0;
        $archives = LogArchivesModel::query()->where('month', $month)->when($log, fn ($q) => $q->where('log', $log))->orderBy('id')->get();
        foreach ($archives as $archive) {
            $archive->update(['restored_at' => now()]);
            $columns = array_flip(array_diff(Schema::connection($archive->getConnectionName())->getColumnListing($this->table($archive->log)), ['id']));
            $this->eachChunk($archive, function (array $entries) use ($archive, $columns, &$rows) {
                $there = $this->month($archive->log, $archive->month)->whereIn('uuid', array_column($entries, 'uuid'))->pluck('uuid')->flip();
                // a new id: the old one may be another entry's by now. The uuid is what the pages and the file know it by.
                $missing = array_values(array_map(fn ($entry) => array_intersect_key($entry, $columns), array_filter($entries, fn ($entry) => ! isset($there[$entry['uuid']]))));
                if ($missing !== []) {
                    $rows += $this->connection()->table($this->table($archive->log))->insertOrIgnore($missing);
                }
            });
        }

        return $rows;
    }

    /** The product's disk (LOG_ARCHIVE_DISK), else local; never a public one, since the files hold addresses and devices. */
    private function disk(): string
    {
        $disk = (string) config('filesystems.log_archive_disk');
        if ($disk === '') {
            return 'local';
        }
        if (config("filesystems.disks.{$disk}.visibility") === 'public') {
            throw new RuntimeException("LOG_ARCHIVE_DISK is {$disk}, a public disk: log archives need a private one.");
        }

        return $disk;
    }

    /** @return int entries written to a new file */
    private function archiveMonth(string $log, Carbon $month): int
    {
        $name = $month->format('Y-m');
        $archives = LogArchivesModel::query()->where('log', $log)->where('month', $name)->orderBy('id')->get();
        if ($archives->contains(fn ($archive) => $archive->restored_at?->gt(now()->subDays(self::RESTORED_DAYS)))) {
            return 0;
        }
        // what a file already holds goes first: a month loaded back, or a run that stopped after writing
        foreach ($archives as $archive) {
            if ($this->month($log, $name)->exists()) {
                $this->removeArchived($archive);
            }
            $archive->restored_at && $archive->update(['restored_at' => null]);
        }
        if (! $this->month($log, $name)->exists()) {
            return 0;
        }

        $archive = $this->write($log, $name, $archives->count() + 1);
        $this->removeArchived($archive);

        return $archive->rows;
    }

    /** Writes the month's entries to a file, reads the file back, and only then records it. */
    private function write(string $log, string $month, int $part): LogArchivesModel
    {
        $temp = $this->temp();
        try {
            $rows = 0;
            $gz = gzopen($temp, 'wb9');
            $this->month($log, $month)->orderBy('id')->chunkById(self::CHUNK, function ($entries) use ($gz, &$rows) {
                foreach ($entries as $entry) {
                    $line = json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                    if (gzwrite($gz, $line) !== strlen($line)) {
                        throw new RuntimeException('The archive file could not be written.');
                    }
                    $rows++;
                }
            });
            if (! gzclose($gz)) {
                throw new RuntimeException('The archive file could not be written.');
            }

            $archive = new LogArchivesModel([
                'log' => $log, 'month' => $month, 'disk' => $this->disk(),
                'path' => 'log-archives/'.substr($month, 0, 4).'/'.$log.'-'.$month.($part > 1 ? "-{$part}" : '').'.jsonl.gz',
                'rows' => $rows, 'bytes' => filesize($temp), 'sha256' => hash_file('sha256', $temp),
            ]);
            $stream = fopen($temp, 'r');
            try {
                if (! Storage::disk($archive->disk)->put($archive->path, $stream)) {
                    throw new RuntimeException('The archive file could not be stored.');
                }
            } finally {
                is_resource($stream) && fclose($stream);
            }
            $this->eachChunk($archive, fn () => null);
            $archive->save();

            return $archive;
        } finally {
            @unlink($temp);
        }
    }

    /** Takes out of the database exactly the entries the file holds. */
    private function removeArchived(LogArchivesModel $archive): void
    {
        $this->eachChunk($archive, fn (array $entries) => $this->month($archive->log, $archive->month)->whereIn('uuid', array_column($entries, 'uuid'))->delete());
    }

    /** Reads the stored file, after checking that it is the one that was written, and gives its entries in chunks. */
    private function eachChunk(LogArchivesModel $archive, callable $each): void
    {
        $temp = $this->temp();
        try {
            $from = Storage::disk($archive->disk)->readStream($archive->path) ?: throw new RuntimeException("The archive {$archive->path} could not be read.");
            file_put_contents($temp, $from);
            is_resource($from) && fclose($from);
            if (! hash_equals($archive->sha256, (string) hash_file('sha256', $temp))) {
                throw new RuntimeException("The archive {$archive->path} is not the file that was written.");
            }

            $gz = gzopen($temp, 'rb');
            $rows = 0;
            $chunk = [];
            while (($line = gzgets($gz)) !== false) {
                $chunk[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $rows++;
                if (count($chunk) === self::CHUNK) {
                    $each($chunk);
                    $chunk = [];
                }
            }
            gzclose($gz);
            if ($chunk !== []) {
                $each($chunk);
            }
            if ($rows !== $archive->rows) {
                throw new RuntimeException("The archive {$archive->path} holds {$rows} entries, not {$archive->rows}.");
            }
        } finally {
            @unlink($temp);
        }
    }

    private function month(string $log, string $month): Builder
    {
        $start = Carbon::createFromFormat('!Y-m', $month, config('app.timezone'));

        return $this->entries($log)->where('created_at', '>=', $this->at($log, $start))->where('created_at', '<', $this->at($log, $start->copy()->addMonth()));
    }

    /** A log's entries that may be archived: of the activity log, only the app's technical lines; of the jobs, finished ones. */
    private function entries(string $log): Builder
    {
        return $this->connection()->table($this->table($log))->whereNotNull('uuid')
            ->when($log === 'app', fn ($q) => $q->where('type', AppLog::TYPE))
            ->when($log === 'jobs', fn ($q) => $q->whereIn('status', QueueRunRowModel::FINISHED_STATUSES));
    }

    /** A moment as the log's created_at holds it: the job history keeps Unix seconds, as Laravel's queue does. */
    private function at(string $log, Carbon $moment): Carbon|int
    {
        return $log === 'jobs' ? $moment->getTimestamp() : $moment;
    }

    private function table(string $log): string
    {
        return match ($log) {
            'requests' => RequestLogsModel::TABLE,
            'sign_ins' => LoginHistoryModel::TABLE,
            'errors' => ErrorLogsModel::TABLE,
            'app' => ActivityLogsModel::TABLE,
            'jobs' => QueueJobLogsModel::TABLE,
            'scheduled' => ScheduledTaskRunsModel::TABLE,
        };
    }

    private function connection(): Connection
    {
        return DB::connection((new LogArchivesModel)->getConnectionName());
    }

    private function temp(): string
    {
        return tempnam(sys_get_temp_dir(), 'log-archive-') ?: throw new RuntimeException('No temporary file could be made.');
    }
}
