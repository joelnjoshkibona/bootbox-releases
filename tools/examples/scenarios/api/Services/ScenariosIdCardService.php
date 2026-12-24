<?php

namespace App\Modules\Custom\Work\Scenarios\Services;

use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;

/** A user's ID card: what is printed on it; whoever follows ID cards is told. */
class ScenariosIdCardService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [];
    }

    protected function process(array $valid, array $params): array
    {
        $user = UsersModel::query()->where('uuid', $params['uuid'])->firstOrFail();
        $card = ['name' => $user->name, 'badge_number' => $user->badge_number, 'username' => $user->username];
        // the bell shows it with the product's own icon, and opens the user's page
        $slug = CurrentOrganization::instance()->get()?->slug;
        app(NotificationDispatchService::class)->dispatchToSubscribers('scenarios.id_card_printed', $card + ['icon' => 'IdCard', 'action_url' => "/{$slug}/users/{$user->uuid}"]);

        return $this->ok($card);
    }
}
