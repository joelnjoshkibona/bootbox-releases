<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationRules;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;

/** Switches one notification action on or off for the current organization only. */
class NotificationRulesSwitchService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['on' => ['required', 'boolean']];
    }

    protected function process(array $valid, array $params): array
    {
        $key = (string) $params['key'];
        if (! NotificationActionsModel::query()->where('action_key', $key)->where('is_active', true)->exists()) {
            throw new ApplicationException(__('There is no such notification.'));
        }
        if (NotificationRules::alwaysOn($key) && ! $valid['on']) {
            throw new ApplicationException(__('Sign-in and account messages are always on.'));
        }
        NotificationRules::set($key, (bool) $valid['on']);

        return $this->ok(['key' => $key, 'on' => (bool) $valid['on']], $valid['on'] ? 'Rule on' : 'Rule off');
    }
}
