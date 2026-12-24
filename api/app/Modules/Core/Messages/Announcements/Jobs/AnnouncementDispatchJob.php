<?php

namespace App\Modules\Core\Messages\Announcements\Jobs;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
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
use Illuminate\Support\Facades\Log;

class AnnouncementDispatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        protected int $announcementId,
        protected array $userIds
    ) {}

    public function handle(): void
    {
        $announcement = AnnouncementsModel::find($this->announcementId);
        if (! $announcement) {
            AppLog::error('Announcements', 'dispatch.missing', 'Announcement not found', ['announcement_id' => $this->announcementId]);

            return;
        }

        // Announcements are always freeform — pre-render content once via simple
        // {{key}} substitution. All recipients share the same rendered body.
        $rendered = [
            'subject' => self::renderAnnouncementContent($announcement->subject ?? '', []),
            'body_html' => self::renderAnnouncementContent($announcement->body_html ?? '', []),
            'body_text' => self::renderAnnouncementContent($announcement->body_text ?? '', []),
        ];

        $channels = $announcement->channels ?? ['email'];

        $notificationIds = [];

        DB::transaction(function () use ($announcement, $rendered, $channels, &$notificationIds) {
            foreach ($this->userIds as $userId) {
                foreach ($channels as $channel) {
                    $notification = NotificationsModel::create([
                        'recipient_user_id' => $userId,
                        'source_type' => 'announcement',
                        'source_id' => $announcement->id,
                        'channel' => $channel,
                        'subject' => $rendered['subject'],
                        'body_html' => $rendered['body_html'],
                        'body_text' => $rendered['body_text'],
                        'status_id' => StatusesModel::PENDING,
                        'dispatch_status' => 'queued',
                        'queued_at' => now(),
                        'attempt_count' => 0,
                        'created_by_id' => $announcement->created_by_id ?? UsersModel::SYSTEM,
                    ]);

                    $notificationIds[] = $notification->id;
                }
            }
        });

        // Dispatch one SendNotificationJob per notification record — each gets
        // independent retry/failure isolation and appears in the dispatch log.
        foreach ($notificationIds as $notificationId) {
            SendNotificationJob::dispatch($notificationId);
        }

        AppLog::info('Announcements', 'dispatch.done', 'Notifications queued', ['announcement_id' => $this->announcementId, 'queued' => count($notificationIds)]);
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
