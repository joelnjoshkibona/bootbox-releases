<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\FixedOtp;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Access\Auth\Services\Security\ChecksPassword;
use App\Modules\Kernel\Messages\Notifications\Mail\OtpVerificationMail;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Sms\SmsGateway;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Starts changing the user's own email or phone: after the password, a 6-digit code goes to the new address, and the
 * change waits (ContactChangeConfirmService) until that code comes back. The old address keeps working until then.
 */
class ContactChangeStartService extends BaseService
{
    use ChecksPassword;

    public const MINUTES = 5;

    /** The change waiting for its code is kept in the cache under this prefix and the user's id. */
    public const CACHE_PREFIX = 'contact_change:';

    public function __construct(private SignInDetailsChanges $changes) {}

    protected function rules(array $data, array $params): array
    {
        $field = ($data['field'] ?? null) === 'phone' ? 'phone' : 'email';

        return [
            'field' => ['required', Rule::in(['email', 'phone'])],
            'value' => $field === 'email' ? ['required', 'email', 'max:255'] : ['required', 'string', 'max:30'],
            'password' => ['required', 'string'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $this->checkPassword($user, $valid['password']);

        $field = $valid['field'];
        $value = $field === 'email' ? mb_strtolower(trim($valid['value'])) : LoginIdentifier::normalizePhone($valid['value']);
        if ($value === null) {
            throw ValidationException::withMessages(['value' => [__('Type the phone number with its country code, like +255700054298.')]]);
        }
        if ($value === $user->{$field}) {
            throw ValidationException::withMessages(['value' => [$field === 'email' ? __('That is already your email address.') : __('That is already your phone number.')]]);
        }
        if (UsersModel::query()->where($field, $value)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['value' => [$field === 'email' ? __('Another account already uses that email address.') : __('Another account already uses that phone number.')]]);
        }
        if ($field === 'phone' && ! $this->changes->canText()) {
            throw new ApplicationException(__('Text messages are not set up here, so a new phone number cannot be confirmed. Ask an administrator to change it.'));
        }

        $code = sprintf('%06d', FixedOtp::code());
        Cache::put(self::CACHE_PREFIX.$user->id, [
            'field' => $field,
            'value' => $value,
            'code' => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(self::MINUTES));

        if ($field === 'email') {
            Mail::to($value)->send(new OtpVerificationMail([
                'code' => $code, 'action_type' => 'Confirm Email', 'name' => $user->name, 'user_name' => $user->name, 'app_name' => config('app.name'),
            ]));
            $sentTo = LoginIdentifier::maskEmail($value);
        } else {
            app(SmsGateway::class)->send($value, __(':app: :code is your code to confirm this phone number. It expires in :minutes minutes.', ['app' => config('app.name'), 'code' => $code, 'minutes' => self::MINUTES]), 'contact-change-'.$user->id.'-'.now()->timestamp);
            $sentTo = mb_substr($value, 0, 4).'•••'.mb_substr($value, -2);
        }

        return $this->ok(['field' => $field, 'sent_to' => $sentTo, 'expires_in_minutes' => self::MINUTES], $field === 'email' ? __('A code was sent to the new email address.') : __('A code was sent to the new phone number.'));
    }
}
