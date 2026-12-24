<?php

namespace App\Modules\Custom\Work\Scenarios\Reports;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Reports\Report;
use Illuminate\Database\Eloquent\Builder;

/** The users and their badge numbers. */
class BadgesReport extends Report
{
    public function key(): string
    {
        return 'badges';
    }

    public function name(): string
    {
        return 'Badges';
    }

    public function module(): string
    {
        return 'Scenarios';
    }

    public function source(): Builder
    {
        return UsersModel::query()->whereNotNull('badge_number')->select(['id', 'name', 'badge_number', 'created_at']);
    }

    public function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'User', 'type' => 'text'],
            ['key' => 'badge_number', 'label' => 'Badge', 'type' => 'text'],
            ['key' => 'created_at', 'label' => 'Added', 'type' => 'date', 'group' => true],
        ];
    }

    public function permission(): string
    {
        return 'Users.list';
    }
}
