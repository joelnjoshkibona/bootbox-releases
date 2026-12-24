<?php

namespace App\Modules\Custom\Work\Scenarios\Services;

use App\Modules\Kernel\Users\Users\Services\UsersListService;

/** The users list sorts and filters by badge number too, and offers it as a filter. */
class ScenariosUsersListService extends UsersListService
{
    protected static array $filterableFields = ['userLocations.location_id', 'name', 'username', 'email', 'phone', 'password', 'password_set_at', 'status_id', 'last_logged_in_at', 'id', 'uuid', 'created_at', 'badge_number'];

    protected static array $sortableFields = ['created_at', 'name', 'username', 'email', 'phone', 'password', 'password_set_at', 'status_id', 'last_logged_in_at', 'id', 'badge_number'];

    public function filterFields(): array
    {
        return [...parent::filterFields(), ['key' => 'badge_number', 'label' => __('Badge'), 'type' => 'text']];
    }
}
