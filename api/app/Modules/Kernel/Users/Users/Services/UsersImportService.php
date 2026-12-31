<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A row of a Users import. A new one is invited as Add user invites (UsersInviteService: by email, else phone, with
 * a main role and a location, and the invitation sent), then given its name and its other contact. An existing
 * user (found by email or phone) is updated in its name and phone only: an import never changes a role or where
 * someone works, nor makes an owner.
 */
class UsersImportService
{
    /** @param  array{uuid?: string}  $params  set when the row updates an existing user */
    public function execute(array $data, array $params = []): array
    {
        return isset($params['uuid']) ? $this->update($data, (string) $params['uuid']) : $this->invite($data);
    }

    private function invite(array $data): array
    {
        $valid = validator($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'main_role' => ['required', 'string', 'in:'.implode(',', array_column(app(UsersImportRoles::class)->options(), 'id'))],
            'location_id' => ['required', 'integer'],
        ], [], ['main_role' => __('users.importMainRole'), 'location_id' => __('users.importLocation')])->validate();
        if (empty($valid['email']) && empty($valid['phone'])) {
            throw ValidationException::withMessages(['email' => [__('users.importContact')]]);
        }
        $phone = empty($valid['phone']) ? null : (LoginIdentifier::normalizePhone($valid['phone'])
            ?? throw ValidationException::withMessages(['phone' => [__('users.importPhone', ['phone' => $valid['phone']])]]));

        return DB::transaction(function () use ($valid, $phone) {
            $contact = $valid['email'] ?? $phone;
            $known = UsersModel::query()->where(str_contains((string) $contact, '@') ? 'email' : 'phone', str_contains((string) $contact, '@') ? mb_strtolower((string) $contact) : $contact)->exists();
            $result = app(UsersInviteService::class)->execute(['contact' => $contact, 'main_role' => $valid['main_role'], 'locations' => [$valid['location_id']]]);
            if (! ($result['status'] ?? false)) {
                return $result;
            }
            $user = UsersModel::query()->where('uuid', $result['data']['user']['uuid'] ?? '')->first();
            if ($user && ! $known) { // someone new: the name and both contacts from the row; a known user keeps their own
                if ($phone !== null && ! empty($valid['email']) && UsersModel::query()->where('phone', $phone)->exists()) {
                    throw ValidationException::withMessages(['phone' => [__('users.importPhoneTaken', ['phone' => $valid['phone']])]]);
                }
                $user->update(array_filter(['name' => $valid['name'], 'phone' => $phone], fn ($v) => $v !== null));
            }

            return $result;
        });
    }

    private function update(array $data, string $uuid): array
    {
        $user = UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->firstOrFail();
        $valid = validator($data, ['name' => ['sometimes', 'required', 'string', 'max:255'], 'phone' => ['sometimes', 'nullable', 'string', 'max:255']])->validate();
        $changes = array_intersect_key($valid, ['name' => true, 'phone' => true]);
        if (isset($changes['phone'])) {
            $changes['phone'] = LoginIdentifier::normalizePhone($changes['phone'])
                ?? throw ValidationException::withMessages(['phone' => [__('users.importPhone', ['phone' => $changes['phone']])]]);
            if (UsersModel::query()->where('phone', $changes['phone'])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['phone' => [__('users.importPhoneTaken', ['phone' => $data['phone']])]]);
            }
        }
        app(SignInDetailsGuard::class)->check($user, $changes);
        $user->update($changes);

        return Helpers::success(['uuid' => $user->uuid], 'Updated');
    }
}
