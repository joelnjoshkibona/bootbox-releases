<?php

namespace App\Modules\Kernel\Messages\Notifications\Messages;

use App\Modules\Kernel\Messages\Notifications\Contracts\NotificationMessage;

/**
 * In-app (bell) message for report.failed, sent to whoever requested a report that could not be
 * generated (GenerateReportJob).
 */
class ReportFailedMessage implements NotificationMessage
{
    public function build(array $data): array
    {
        $type = $data['report_type'] ?? 'requested';
        $reason = $data['error_message'] ?? null;

        return [
            'subject' => "Your {$type} report failed",
            'body' => "Your {$type} report could not be generated".($reason ? ": {$reason}" : '.').' You can request it again from Reports.',
        ];
    }
}
