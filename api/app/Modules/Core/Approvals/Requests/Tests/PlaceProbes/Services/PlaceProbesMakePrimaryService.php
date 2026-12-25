<?php

namespace App\Modules\Core\Approvals\Requests\Tests\PlaceProbes\Services;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Actions\ModuleAction;
use Illuminate\Database\Eloquent\Model;

/** Makes the place the user's main one, and their other places not: each through its model, so the journal sees it. */
class PlaceProbesMakePrimaryService extends ModuleAction
{
    public function handle(Model $record, array $data): void
    {
        UserLocationsModel::withoutGlobalScopes()->where('user_id', $record->user_id)->whereKeyNot($record->getKey())
            ->where('is_primary', true)->get()->each(fn (UserLocationsModel $other) => $other->update(['is_primary' => false]));
        $record->update(['is_primary' => true]);
    }
}
