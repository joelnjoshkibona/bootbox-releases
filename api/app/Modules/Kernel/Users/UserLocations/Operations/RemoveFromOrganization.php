<?php

namespace App\Modules\Kernel\Users\UserLocations\Operations;

use App\Modules\Kernel\Users\UserLocations\Services\UserRemovalService;
use App\Modules\Kernel\Users\Users\Services\UsersInOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\RecordOperation;
use Illuminate\Database\Eloquent\Model;

/** Removing a user from the organization: from all of its locations. Their account stays. */
class RemoveFromOrganization implements RecordOperation
{
    public function __construct(private UserRemovalService $removal) {}

    public function permissions(): array
    {
        return RemoveFromLocation::PERMISSIONS;
    }

    public function subjectType(): string
    {
        return 'Users';
    }

    public function find(string $uuid): Model
    {
        $user = UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->firstOrFail();
        abort_unless(UsersInOrganization::rows((int) $user->id)->exists(), 404);

        return $user;
    }

    public function label(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    public function locationId(Model $record): ?int
    {
        return UsersInOrganization::primaryRow((int) $record->getKey())?->location_id;
    }

    public function refusal(Model $record): ?string
    {
        /** @var UsersModel $record */
        return $this->removal->organizationRefusal($record);
    }

    public function run(Model $record, array $values = []): void
    {
        /** @var UsersModel $record */
        $this->removal->fromOrganization($record);
    }
}
