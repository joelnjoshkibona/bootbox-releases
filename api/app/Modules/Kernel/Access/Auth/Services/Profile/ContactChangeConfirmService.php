<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Finishes changing the user's own email or phone with the code sent to the new address. The old address is told. Five
 * wrong codes end the attempt; so does the code expiring.
 */
class ContactChangeConfirmService extends BaseService
{
    private const ATTEMPTS = 5;

    public function __construct(private SignInDetailsChanges $changes) {}

    protected function rules(array $data, array $params): array
    {
        return ['code' => ['required', 'string']];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $key = ContactChangeStartService::CACHE_PREFIX.$user->id;
        $pending = Cache::get($key);
        if (! $pending) {
            throw new ApplicationException(__('The code has expired. Start the change again.'));
        }

        if (! Hash::check(trim($valid['code']), $pending['code'])) {
            $pending['attempts']++;
            $pending['attempts'] >= self::ATTEMPTS ? Cache::forget($key) : Cache::put($key, $pending, now()->addMinutes(ContactChangeStartService::MINUTES));
            throw ValidationException::withMessages(['code' => [$pending['attempts'] >= self::ATTEMPTS ? __('Too many wrong codes. Start the change again.') : __('That code is not right.')]]);
        }
        Cache::forget($key);

        $field = $pending['field'];
        if (UsersModel::query()->where($field, $pending['value'])->whereKeyNot($user->id)->exists()) {
            throw new ApplicationException($field === 'email' ? __('Another account already uses that email address.') : __('Another account already uses that phone number.'));
        }

        $before = [$field => $user->{$field}];
        $user->forceFill([$field => $pending['value'], 'updated_by_id' => $user->id])->save();
        $this->changes->tell($user, $before, false);

        return $this->ok([$field => $pending['value']], $field === 'email' ? 'Your email address is changed.' : 'Your phone number is changed.');
    }
}
