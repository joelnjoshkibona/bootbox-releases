<?php

namespace App\Modules\Core\Work\Reports\Services;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\AppLog;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * the file a run makes is its requester's own. It is kept on the private disk under the run (never as a Media
 * row, so the Files page and Media.list never show it), downloaded only through the run with the requester's token,
 * and deleted when it expires: `report_files_keep_days` days after it was made (7 by default, set in Settings), by the
 * daily `reports:expire` task. A run finished before files were private still has a Media file; it is served and
 * expired the same way.
 */
final class ReportFilesService
{
    public const DISK = 'local';

    public const KEEP_DAYS = 7;

    public function keepDays(): int
    {
        return max(1, min(365, (int) SettingsModel::getSetting('report_files_keep_days', self::KEEP_DAYS)));
    }

    /** Moves the temporary file $path into the run's private place and returns where it is kept. */
    public function store(ReportsModel $run, string $path, string $name): string
    {
        $safe = trim(str_replace(['/', '\\', "\0"], '-', $name)) ?: 'report';
        $target = 'report-runs/'.$run->uuid.'/'.$safe;
        $stream = fopen($path, 'r');
        try {
            Storage::disk(self::DISK)->put($target, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $target;
    }

    public function hasFile(ReportsModel $run): bool
    {
        // an import that imported nothing still gives back its rows, with why
        $done = $run->status === 'completed' || ($run->status === 'failed' && $run->type === ImportRunService::TYPE);

        return $done && ($run->file_path || $run->media_id);
    }

    /** The run's file as a download named as its page shows it. */
    public function download(ReportsModel $run): mixed
    {
        $name = (string) ($run->result['rows_file']['name'] ?? $run->result['file'] ?? ''); // an import's file is its rows that did not go in
        if ($run->file_path) {
            $disk = Storage::disk(self::DISK);
            abort_unless($disk->exists($run->file_path), 410, __('This file is no longer kept.'));

            return $disk->download($run->file_path, $name !== '' ? $name : basename($run->file_path));
        }

        $response = app(MediaService::class)->getFileResponseForDownload((int) $run->media_id);
        if ($name !== '' && $response instanceof Response && $response->isSuccessful()) {
            $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?: 'report';
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, str_replace(['/', '\\'], '-', $name), str_replace(['/', '\\', '%'], '-', $ascii)));
        }

        return $response;
    }

    /** Deletes the run's file and marks the run expired; the run itself (what was asked) stays, so it can be run again. */
    public function expire(ReportsModel $run): void
    {
        if ($run->file_path) {
            Storage::disk(self::DISK)->deleteDirectory(dirname($run->file_path));
        }
        if ($run->media_id) {
            try {
                app(MediaService::class)->deleteFile((int) $run->media_id, [['reports', $run->id]]);
            } catch (\Throwable $e) {
                AppLog::warning('Reports', 'file.expire_failed', 'An expired run\'s file could not be deleted', ['run' => $run->id, ...AppLog::reason($e)]);
            }
        }
        $run->update(['status' => 'expired', 'file_path' => null, 'media_id' => null]);
    }
}
