<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\Services\Security\ChecksPassword;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Changes the user's own username after the password; their email is told. No code: a username is not an address. */
class UsernameChangeService extends BaseService
{
    use ChecksPassword;

    public function __construct(private SignInDetailsChanges $changes) {}

    protected function rules(array $data, array $params): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore(Auth::id())],
            'password' => ['required', 'string'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $this->checkPassword($user, $valid['password']);

        $before = ['username' => $user->username];
        $user->forceFill(['username' => $valid['username'], 'updated_by_id' => $user->id])->save();
        $this->changes->tell($user, $before, false);

        return $this->ok(['username' => $user->username], 'Your username is changed.');
    }
}
