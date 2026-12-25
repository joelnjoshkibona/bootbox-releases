<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationRules;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\DB;

/**
 * NotificationDispatchService
 *
 * Entry point for the action-driven notification pipeline.
 *
 * Usage:
 *   $this->dispatch(
 *       userId:    $user->id,
 *       actionKey: 'user.registered',
 *       data:      ['name' => $user->name, 'email' => $user->email]
 *   );
 *
 * For each active mapping on the action:
 *   1. Creates a notifications record with dispatch_status = queued, status = PENDING
 *   2. Dispatches SendNotificationJob to the queue
 */
class NotificationDispatchService
{
    /**
     * Dispatch notifications for a given action key to a specific user.
     *
     * @param  int  $userId  The recipient user ID
     * @param  string  $actionKey  The action key e.g. 'user.registered'
     * @param  array  $data  Placeholder resolution data e.g. ['name' => 'John']; 'needs_permission' => 'Tasks.view' keeps it out of the bell of a user who may no longer see what it is about
     * @param  list<string>|null  $channels  only these of the action's channels (a subscription's choice); null for all
     * @return array Array of created notification IDs
     *
     * @throws ApplicationException
     */
    public function dispatch(int $userId, string $actionKey, array $data = [], ?array $channels = null): array
    {
        $action = NotificationActionsModel::where('action_key', $actionKey)
            ->where('is_active', true)
            ->first();

        if (! $action) {
            throw new ApplicationException(
                "No active notification action found for key '{$actionKey}'."
            );
        }
        if (! NotificationRules::isOn($actionKey)) {
            return []; // this organization switched it off
        }

        $pendingStatus = StatusesModel::find(StatusesModel::PENDING);

        if (! $pendingStatus) {
            throw new ApplicationException(
                'Pending status (id='.StatusesModel::PENDING.') not found. Ensure statuses are seeded.'
            );
        }

        $mappings = $action->mappings()->where('is_active', true)
            ->when($channels !== null, fn ($q) => $q->whereIn('channel', $channels))->get();

        if ($mappings->isEmpty()) {
            return [];
        }

        $notificationIds = [];

        DB::transaction(function () use ($userId, $action, $mappings, $pendingStatus, $data, &$notificationIds) {
            foreach ($mappings as $mapping) {
                $notification = NotificationsModel::create([
                    'recipient_user_id' => $userId,
                    'notification_action_id' => $action->id,
                    'channel' => $mapping->channel,
                    'status_id' => $pendingStatus->id,
                    'dispatch_status' => 'queued',
                    'queued_at' => now(),
                    'data' => $data,
                    'attempt_count' => 0,
                    'created_by_id' => $userId,
                ]);

                $notificationIds[] = $notification->id;
            }
        });

        foreach ($notificationIds as $notificationId) {
            SendNotificationJob::dispatch($notificationId);
        }

        return $notificationIds;
    }

    /**
     * Dispatch notifications to all active subscribers of a given action key, in the current organization: a user who
     * follows it, and every active user holding a role that follows it (as their main role or one of their roles), each
     * once, on the channels their subscriptions chose (none chosen means all of the action's). Subscriptions and users
     * belong to an organization through their locations: one at another organization's location is left out, and a
     * subscription with no location counts in each organization its user works in. Each recipient gets independent
     * retry/failure isolation.
     *
     * @param  string  $actionKey  The action key e.g. 'order.created'
     * @param  array  $data  Placeholder resolution data
     * @return array Flat array of all created notification IDs
     */
    public function dispatchToSubscribers(string $actionKey, array $data = []): array
    {
        $action = NotificationActionsModel::where('action_key', $actionKey)
            ->where('is_active', true)
            ->first();

        if (! $action || ! NotificationRules::isOn($actionKey)) {
            return [];
        }

        $here = $this->organizationLocations();
        /** @var array<int, list<string>|null> $channelsFor a recipient's channels; null for all */
        $channelsFor = [];
        $subscriptions = NotificationSubscriptionsModel::query()
            ->where('notification_action_id', $action->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('location_id')->orWhereIn('location_id', $here))->get();
        foreach ($subscriptions as $subscription) {
            $users = match ($subscription->subscriber_type) {
                'user' => [(int) $subscription->subscriber_id],
                'role' => $this->holders((int) $subscription->subscriber_id, $here),
                default => [],
            };
            foreach ($users as $userId) {
                if (array_key_exists($userId, $channelsFor) && $channelsFor[$userId] === null) {
                    continue; // already on every channel
                }
                $chosen = $subscription->channels ?: null;
                $channelsFor[$userId] = $chosen === null ? null : array_values(array_unique([...($channelsFor[$userId] ?? []), ...$chosen]));
            }
        }

        $hereUsers = UserLocationsModel::query()->whereIn('location_id', $here)->whereIn('user_id', array_keys($channelsFor))->pluck('user_id')->all();
        $active = UsersModel::query()->whereIn('id', $hereUsers)->where('status_id', StatusesModel::ACTIVE)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $allNotificationIds = [];
        foreach ($channelsFor as $userId => $channels) {
            if (in_array($userId, $active, true)) {
                $allNotificationIds = array_merge($allNotificationIds, $this->dispatch($userId, $actionKey, $data, $channels));
            }
        }

        return $allNotificationIds;
    }

    /**
     * @param  list<int>  $here  the organization's locations
     * @return list<int> the users who hold a role at one of them, as their main role or one of their custom roles
     */
    private function holders(int $roleId, array $here): array
    {
        return UserLocationsModel::query()->whereIn('location_id', $here)
            ->where(fn ($q) => $q->where('role_id', $roleId)->orWhereJsonContains('roles', $roleId))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> the current organization's locations, none outside one */
    private function organizationLocations(): array
    {
        $org = CurrentOrganization::instance()->id();

        return $org === null ? [] : LocationsModel::query()->withoutGlobalScopes()->where('organization_id', $org)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
