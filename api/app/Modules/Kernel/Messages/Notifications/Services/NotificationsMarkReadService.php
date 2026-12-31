<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Marks a notification as read for the authenticated user.
 * Sets read_at = now() and transitions status to the READ status code
 * for the Notifications module (if it exists in the statuses table).
 */
class NotificationsMarkReadService
{
    public function execute(array $data = [], array $params = []): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);

            $notification = NotificationsModel::where('uuid', $validParams['uuid'])->first();

            if (! $notification) {
                DB::rollBack();

                return Helpers::error(__('messages.not_found', ['resource' => 'Notification']), 404);
            }

            // Gate: authenticated user may only mark their own notifications as read
            if ($notification->recipient_user_id !== Auth::id()) {
                DB::rollBack();

                return Helpers::error(__('messages.notification_unauthorized'), 403);
            }

            // Idempotent — if already read, return success without updating
            if ($notification->read_at !== null) {
                // 'templateChannel' was removed — NotificationsModel has no such relation.
                $notification->load(['recipient', 'action', 'status']);
                DB::commit();

                return Helpers::success($notification->toArray(), __('messages.notification_already_read'));
            }

            $updateData = [
                'read_at' => now(),
                'updated_by_id' => Auth::id(),
            ];

            // Mark as Active when read
            $updateData['status_id'] = StatusesModel::ACTIVE;

            $notification->update($updateData);
            // 'templateChannel' was removed — NotificationsModel has no such relation.
            $notification->refresh()->load(['recipient', 'action', 'status']);

            DB::commit();

            return Helpers::success($notification->toArray(), __('messages.notification_marked_read'));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        $rules = [
            'uuid' => 'required|string|exists:'.NotificationsModel::TABLE.',uuid',
        ];

        $validator = Validator::make($params, $rules);
        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }
}
