<?php

namespace App\Modules\Kernel\Users\Users\Operations;

use App\Modules\Kernel\Users\Users\Services\UsersForceResetPasswordService;
use App\Modules\Kernel\Users\Users\Services\UsersInOrganization;
use App\Modules\Kernel\Users\Users\Services\UsersResetLink;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\RecordOperation;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;

/**
 * Sending a user a link to set a new password: they are signed out everywhere and wait for a new password. Once a request
 * for it is approved the link is sent then; a user who left meanwhile, or has no email now, is said so on the request.
 */
class ForceResetPassword implements RecordOperation
{
    public const KEY = 'forceResetPassword';

    public function permissions(): array
    {
        return ['Users.forceResetPassword'];
    }

    public function subjectType(): string
    {
        return 'Users';
    }

    public function find(string $uuid): Model
    {
        return UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->firstOrFail();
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
        return app(UsersResetLink::class)->refusal($record);
    }

    public function run(Model $record, array $values = []): void
    {
        $answer = app(UsersForceResetPasswordService::class)->execute(['uuid' => (string) $record->getAttribute('uuid')]);
        if (! ($answer['status'] ?? false)) {
            throw new ApplicationException((string) $answer['message']);
        }
    }
}
