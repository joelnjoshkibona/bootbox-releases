<?php

namespace App\Modules\Custom\Work\Scenarios\Figures;

use App\Modules\Core\Work\Dashboard\DashboardFigure;
use App\Modules\Kernel\Users\Users\UsersModel;

/** Home's tile: how many users carry a badge. */
class BadgedUsersFigure implements DashboardFigure
{
    public function key(): string
    {
        return 'badged_users';
    }

    public function label(): string
    {
        return __('Users with a badge');
    }

    public function icon(): string
    {
        return 'IdCard';
    }

    public function value(): int
    {
        return UsersModel::query()->whereNotNull('badge_number')->count();
    }

    public function hint(): ?string
    {
        return null;
    }

    public function permission(): ?string
    {
        return 'Users.list';
    }
}
