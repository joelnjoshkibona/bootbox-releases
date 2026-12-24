<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Kernel\Messages\Notifications\UserNotificationPreferencesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * the signed-in user's approval notification channels in this organization (profile › Notification settings).
 * Email, SMS and push can be turned off; in-app can't. A step marked required ignores the choice.
 */
class MyNotificationSettingsService
{
    public const CHANNELS = ['email', 'sms', 'push'];

    public function show(): array
    {
        return Helpers::success($this->current(), 'Record fetched successfully');
    }

    public function update(array $data): array
    {
        $valid = validator($data, [
            'email' => ['required', 'boolean'],
            'sms' => ['required', 'boolean'],
            'push' => ['required', 'boolean'],
        ])->validate();

        $userId = (int) Auth::id();
        $organizationId = (int) CurrentOrganization::instance()->id();
        DB::transaction(function () use ($valid, $userId, $organizationId) {
            foreach (self::CHANNELS as $channel) {
                UserNotificationPreferencesModel::query()->updateOrCreate(
                    ['organization_id' => $organizationId, 'user_id' => $userId, 'category' => UserNotificationPreferencesModel::CATEGORY_APPROVALS, 'channel' => $channel],
                    ['enabled' => (bool) $valid[$channel], 'created_by_id' => $userId, 'updated_by_id' => $userId]
                );
            }
        });

        return Helpers::success($this->current(), 'Notification settings saved');
    }

    private function current(): array
    {
        $userId = (int) Auth::id();
        $off = UserNotificationPreferencesModel::query()->where('user_id', $userId)
            ->where('category', UserNotificationPreferencesModel::CATEGORY_APPROVALS)->where('enabled', false)->pluck('channel')->all();
        $user = DB::table('users')->where('id', $userId)->first(['phone']);

        return [
            'email' => ! in_array('email', $off, true),
            'sms' => ! in_array('sms', $off, true),
            'push' => ! in_array('push', $off, true),
            'has_phone' => ! empty($user?->phone),
            'has_push' => DB::table('user_device_tokens')->where('user_id', $userId)->where('is_active', true)->whereNull('deleted_at')->exists(),
        ];
    }
}
