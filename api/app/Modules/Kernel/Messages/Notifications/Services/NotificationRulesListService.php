<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationRules;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Support\Helpers;

/**
 * The Notifications Rules tab: every notification action the platform sends, in words, with the channels its message
 * goes out on, the roles and users of this organization that follow it on top of whom it always tells, and whether
 * this organization has it on.
 */
class NotificationRulesListService
{
    public function execute(): array
    {
        $actions = NotificationActionsModel::query()->where('is_active', true)->orderBy('module')->orderBy('label')->get();
        $ids = $actions->pluck('id')->all();
        $channels = NotificationMappingsModel::query()->whereIn('notification_action_id', $ids)->where('is_active', true)
            ->get(['notification_action_id', 'channel'])->groupBy('notification_action_id');
        $followers = NotificationSubscriptionsModel::query()->with('subscriber')->whereIn('notification_action_id', $ids)
            ->where('is_active', true)->get()->groupBy('notification_action_id');
        $off = NotificationRules::off();

        $rows = $actions->map(fn (NotificationActionsModel $a) => [
            'key' => $a->action_key,
            'label' => $a->label,
            'description' => $a->description,
            'module' => $a->module,
            'channels' => $channels->get($a->id, collect())->pluck('channel')->unique()->values()->all(),
            'followers' => $followers->get($a->id, collect())
                ->map(fn (NotificationSubscriptionsModel $s) => ['type' => $s->subscriber_type, 'name' => (string) ($s->subscriber?->name ?? '')])
                ->filter(fn (array $f) => $f['name'] !== '')->values()->all(),
            'always_on' => NotificationRules::alwaysOn($a->action_key),
            'on' => NotificationRules::alwaysOn($a->action_key) || ! in_array($a->action_key, $off, true),
        ])->values()->all();

        return Helpers::success($rows);
    }
}
