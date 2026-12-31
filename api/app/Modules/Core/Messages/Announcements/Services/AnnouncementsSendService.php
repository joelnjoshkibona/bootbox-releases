<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Core\Messages\Announcements\Jobs\AnnouncementCsvDispatchJob;
use App\Modules\Core\Messages\Announcements\Jobs\AnnouncementDispatchJob;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnnouncementsSendService
{
    public function execute(array $data, array $params): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = AnnouncementsModel::where('uuid', $validParams['uuid'])->first();
            if (! $model) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Record']), 404);
            }
            $result = $this->process($data, $model);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator($params, [
            'uuid' => ['required', 'string', 'exists:announcements,uuid'],
        ])->validate();
    }

    public function process(array $data, AnnouncementsModel $model): array
    {
        if (! in_array($model->status, ['draft', 'scheduled'])) {
            throw new ApplicationException(__('Only draft or scheduled announcements can be sent.'));
        }

        if ($model->csv_media_id) {
            // Recipients come from the CSV — dispatch the CSV processing job
            AnnouncementCsvDispatchJob::dispatch($model->id);
        } else {
            $userIds = $this->resolveRecipientUserIds($model->recipients ?? []);
            if (empty($userIds)) {
                throw new ApplicationException(__('No valid recipients could be resolved from the announcement recipients list.'));
            }
            AnnouncementDispatchJob::dispatch($model->id, $userIds);
        }

        $model->update([
            'status' => 'sent',
            'sent_at' => now(),
            'updated_by_id' => Auth::id(),
        ]);

        return Helpers::success($model->fresh()->toArray(), __('messages.announcement_sent'));
    }

    protected function resolveRecipientUserIds(array $recipients): array
    {
        $userIds = [];

        foreach ($recipients as $recipient) {
            if ($recipient['type'] === 'user') {
                $userIds[] = (int) $recipient['id'];
            } elseif ($recipient['type'] === 'role') {
                $role = RolesModel::with('users')->find($recipient['id']);
                if ($role) {
                    foreach ($role->users as $user) {
                        $userIds[] = $user->id;
                    }
                }
            }
        }

        return array_values(array_unique($userIds));
    }
}
