<?php

namespace App\Modules\Core\Messages\Announcements\Jobs;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\AppLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AnnouncementCsvDispatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(protected int $announcementId) {}

    public function handle(): void
    {
        $announcement = AnnouncementsModel::with('csvMedia')->find($this->announcementId);

        if (! $announcement || ! $announcement->csvMedia) {
            AppLog::error('Announcements', 'csv.missing', 'Announcement or its CSV not found', ['announcement_id' => $this->announcementId]);

            return;
        }

        $handle = $announcement->csvMedia->readStream(); // wherever the file is kept

        if (! $handle) {
            AppLog::error('Announcements', 'csv.unreadable', 'The CSV could not be opened', ['announcement_id' => $this->announcementId]);

            return;
        }

        $rawHeaders = fgetcsv($handle);
        if (! $rawHeaders) {
            fclose($handle);
            AppLog::error('Announcements', 'csv.empty', 'The CSV is empty', ['announcement_id' => $this->announcementId]);

            return;
        }

        $headers = array_map('trim', $rawHeaders);
        $emailIndex = array_search('email', $headers);
        $phoneIndex = array_search('phone', $headers);

        if ($emailIndex === false && $phoneIndex === false) {
            fclose($handle);
            AppLog::error('Announcements', 'csv.columns', 'The CSV has no email or phone column', ['announcement_id' => $this->announcementId]);

            return;
        }

        $notificationIds = [];
        $skippedRows = []; // ['skip_reason' => ..., ...original row data...]
        $totalRows = 0;

        DB::transaction(function () use ($announcement, $handle, $headers, $emailIndex, $phoneIndex, &$notificationIds, &$skippedRows, &$totalRows) {
            while (($row = fgetcsv($handle)) !== false) {
                $totalRows++;

                // Malformed row — column count mismatch
                if (count($row) !== count($headers)) {
                    $padded = array_pad(array_map('trim', $row), count($headers), '');
                    $rowData = array_combine($headers, $padded);
                    $rowData['skip_reason'] = 'Malformed row (expected '.count($headers).' columns, got '.count($row).')';
                    $skippedRows[] = $rowData;

                    continue;
                }

                $rowData = array_combine($headers, array_map('trim', $row));

                $hasEmail = $emailIndex !== false && ! empty($rowData['email']);
                $hasPhone = $phoneIndex !== false && ! empty($rowData['phone']);

                if (! $hasEmail && ! $hasPhone) {
                    $rowData['skip_reason'] = 'Missing both email and phone';
                    $skippedRows[] = $rowData;

                    continue;
                }

                // Announcements are always freeform — render content per row via simple {{key}} substitution.
                $rendered = [
                    'subject' => self::renderAnnouncementContent($announcement->subject ?? '', $rowData),
                    'body_html' => self::renderAnnouncementContent($announcement->body_html ?? '', $rowData),
                    'body_text' => self::renderAnnouncementContent($announcement->body_text ?? '', $rowData),
                ];

                $systemUserId = $announcement->created_by_id ?? UsersModel::SYSTEM;

                if ($hasEmail) {
                    $notification = NotificationsModel::create([
                        'recipient_email' => $rowData['email'],
                        'source_type' => 'announcement',
                        'source_id' => $announcement->id,
                        'channel' => 'email',
                        'subject' => $rendered['subject'],
                        'body_html' => $rendered['body_html'],
                        'body_text' => $rendered['body_text'],
                        'data' => $rowData,
                        'status_id' => StatusesModel::PENDING,
                        'dispatch_status' => 'queued',
                        'queued_at' => now(),
                        'attempt_count' => 0,
                        'created_by_id' => $systemUserId,
                    ]);
                    $notificationIds[] = $notification->id;
                }

                if ($hasPhone) {
                    $notification = NotificationsModel::create([
                        'source_type' => 'announcement',
                        'source_id' => $announcement->id,
                        'channel' => 'sms',
                        'subject' => $rendered['subject'],
                        'body_text' => $rendered['body_text'],
                        'data' => array_merge($rowData, ['phone_number' => $rowData['phone']]),
                        'status_id' => StatusesModel::PENDING,
                        'dispatch_status' => 'queued',
                        'queued_at' => now(),
                        'attempt_count' => 0,
                        'created_by_id' => $systemUserId,
                    ]);
                    $notificationIds[] = $notification->id;
                }
            }
        });

        fclose($handle);

        // Store skipped rows as a downloadable CSV file
        $skippedMediaId = null;
        if (! empty($skippedRows)) {
            $skippedMediaId = self::storeSkippedCsv($skippedRows, $headers, $announcement->id);
        }

        // Update announcement stats
        $announcement->update([
            'csv_total_rows' => $totalRows,
            'csv_skipped_count' => count($skippedRows),
            'csv_skipped_media_id' => $skippedMediaId,
        ]);

        foreach ($notificationIds as $notificationId) {
            SendNotificationJob::dispatch($notificationId);
        }

        AppLog::info('Announcements', 'csv.done', 'Notifications queued from a CSV', [
            'announcement_id' => $this->announcementId, 'rows' => $totalRows, 'queued' => count($notificationIds), 'skipped' => count($skippedRows),
        ]);
    }

    protected static function storeSkippedCsv(array $skippedRows, array $originalHeaders, int $announcementId): int
    {
        // Build CSV with skip_reason as the first column
        $csvHeaders = array_merge(['skip_reason'], $originalHeaders);

        $lines = [];
        $lines[] = self::formatCsvRow($csvHeaders);
        foreach ($skippedRows as $row) {
            $ordered = array_merge(
                ['skip_reason' => $row['skip_reason'] ?? ''],
                array_intersect_key($row, array_flip($originalHeaders))
            );
            // Ensure all original columns are present even if missing
            foreach ($originalHeaders as $col) {
                $ordered[$col] = $ordered[$col] ?? '';
            }
            $lines[] = self::formatCsvRow(array_values($ordered));
        }

        $csvContent = implode("\n", $lines);
        $storagePath = 'media/'.bin2hex(random_bytes(16)).'_skipped.csv';

        $disk = MediaModel::diskForNew();
        Storage::disk($disk)->put($storagePath, $csvContent);

        $media = MediaModel::create([
            'original_name' => 'announcement_'.$announcementId.'_skipped_rows.csv',
            'extension' => 'csv',
            'mime_type' => 'text/csv',
            'size' => strlen($csvContent),
            'file_path' => $storagePath,
            'disk' => $disk,
            'sha256' => hash('sha256', $csvContent),
        ]);

        return $media->id;
    }

    protected static function formatCsvRow(array $values): string
    {
        return implode(',', array_map(function ($v) {
            $escaped = str_replace('"', '""', (string) $v);

            return '"'.$escaped.'"';
        }, $values));
    }

    /**
     * Simple {{key}} placeholder substitution against freeform announcement content.
     * Unmatched tokens are left in place. Replaces the old TemplateRenderService pass.
     */
    private static function renderAnnouncementContent(string $content, array $data): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', fn ($m) => $data[$m[1]] ?? $m[0], $content);
    }
}
