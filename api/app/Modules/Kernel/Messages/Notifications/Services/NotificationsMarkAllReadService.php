<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Marks every unread notification belonging to the authenticated user as
 * read in one query -- the bulk counterpart to NotificationsMarkReadService,
 * which only handles one uuid at a time. No separate route param/uuid: this
 * is always scoped to Auth::id(), the same ownership boundary
 * NotificationsMarkReadService enforces per-row.
 */
class NotificationsMarkAllReadService
{
    public function execute(): array
    {
        DB::beginTransaction();
        try {
            $updated = NotificationsModel::where('recipient_user_id', Auth::id())
                ->whereNull('read_at')
                ->update([
                    'read_at' => now(),
                    'status_id' => StatusesModel::ACTIVE,
                    'updated_by_id' => Auth::id(),
                ]);

            DB::commit();

            return Helpers::success(['updated' => $updated], __('messages.notifications_all_marked_read'));
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }
}
