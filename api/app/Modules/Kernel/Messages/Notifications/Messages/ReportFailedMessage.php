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
        $type = $data['report_type'] ?? __('requested');
        $reason = $data['error_message'] ?? null;

        return [
            'subject' => __('Your :report report failed', ['report' => $type]),
            'body' => __($reason ? 'Your :report report could not be generated: :reason You can request it again from Reports.' : 'Your :report report could not be generated. You can request it again from Reports.', ['report' => $type, 'reason' => $reason]),
        ];
    }
}
