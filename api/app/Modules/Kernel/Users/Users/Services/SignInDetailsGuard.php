<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;

/**
 * Who may change how another user signs in, or switch them off. An account is one for every organization its user is in, so
 * an administrator of one of them may not take it over or close it for the others; and nobody does it to a user whose main
 * role is above theirs. The user themselves, the developer and commands may.
 */
class SignInDetailsGuard
{
    private const FIELDS = ['username', 'email', 'phone', 'password', 'status_id'];

    /** @param  array<string, mixed>  $data  the values about to be saved */
    public function check(UsersModel $user, array $data): void
    {
        $changed = array_values(array_filter(self::FIELDS, fn (string $f) => array_key_exists($f, $data) && ! $this->same($user, $f, $data[$f])));
        if ($changed === [] || UsersInOrganization::actorIsPlatform() || (string) auth()->id() === (string) $user->id) {
            return;
        }
        $why = match (true) {
            $this->isElsewhere($user) => 'This user is in another organization too, so only they can change how they sign in, and they cannot be switched off here. Remove them from this organization instead.',
            UsersInOrganization::rank(UsersInOrganization::mainRoleKey((int) $user->id)) < UsersInOrganization::rank(UsersInOrganization::mainRoleKey((int) auth()->id())) => 'Their main role is above yours.',
            default => null,
        };
        if ($why !== null) {
            throw new ApplicationException($why, array_fill_keys($changed, [$why]));
        }
    }

    private function same(UsersModel $user, string $field, mixed $value): bool
    {
        return $field === 'password' ? in_array($value, [null, ''], true) : (string) $user->getRawOriginal($field) === (string) $value;
    }

    private function isElsewhere(UsersModel $user): bool
    {
        $here = UsersInOrganization::rows((int) $user->id)->pluck('id');

        return UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $user->id)->whereNotIn('id', $here)->exists();
    }
}
