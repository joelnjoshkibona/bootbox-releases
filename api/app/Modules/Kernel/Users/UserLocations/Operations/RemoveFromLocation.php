<?php

namespace App\Modules\Kernel\Users\UserLocations\Operations;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\Services\UserRemovalService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\RecordOperation;
use Illuminate\Database\Eloquent\Model;

/** Removing a user from a location: the record is the user's assignment there. */
class RemoveFromLocation implements RecordOperation
{
    public function __construct(private UserRemovalService $removal) {}

    /** The Locations page, the assignment's own route, the user's locations. */
    public const PERMISSIONS = ['Users.manageRoles', 'UserLocations.delete', 'Users.edit'];

    public function permissions(): array
    {
        return self::PERMISSIONS;
    }

    public function subjectType(): string
    {
        return 'UserLocations';
    }

    public function find(string $uuid): Model
    {
        // of this organization's locations only
        return UserLocationsModel::applyRecordScope(UserLocationsModel::query())->whereIn('location_id', LocationsModel::query()->select('id'))->where('uuid', $uuid)->firstOrFail();
    }

    public function label(Model $record): string
    {
        return UsersModel::query()->whereKey($record->getAttribute('user_id'))->value('name').' · '.LocationsModel::query()->whereKey($record->getAttribute('location_id'))->value('name');
    }

    public function locationId(Model $record): ?int
    {
        return (int) $record->getAttribute('location_id');
    }

    public function refusal(Model $record): ?string
    {
        /** @var UserLocationsModel $record */
        return $this->removal->locationRefusal($record);
    }

    public function run(Model $record, array $values = []): void
    {
        /** @var UserLocationsModel $record */
        $this->removal->fromLocation($record);
    }
}
