<?php

namespace App\Modules\Core\Approvals\Requests\Commands;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalNotifier;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Console\Command;

/** sends the SMS and push held for quiet hours once they end, and the reminders that are due. */
class ApprovalNotificationsCommand extends Command
{
    protected $signature = 'approvals:notify';

    protected $description = 'Send held approval notices whose quiet hours ended, and due reminders';

    public function handle(): int
    {
        $released = ApprovalNotifier::releaseHeld();
        $reminded = 0;
        $open = CurrentOrganization::instance()->outside(fn () => RequestsModel::withoutGlobalScopes()->whereIn('status', ApprovalEngine::OPEN)->orderBy('id')->get());
        foreach ($open as $request) {
            $reminded += ApprovalNotifier::remindIfDue($request) ? 1 : 0;
        }
        $this->info("Released {$released} held notification(s); sent {$reminded} reminder(s).");

        return 0;
    }
}
