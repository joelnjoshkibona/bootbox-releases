<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoStepOwed;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\Auth;

class ViewProfileService
{
    public function execute(array $data)
    {
        return $this->process($data);
    }

    public function process(array $data): array
    {
        $user = Auth::user();
        $user->load(['status']);
        $userData = $user->toArray();
        $locationId = isset($data['location_id']) ? (int) $data['location_id'] : null;

        // While View as is open these are the viewed user's or role's permissions.
        $preview = app(PreviewedAccess::class);
        if ($preview->isRole()) {
            $permissions = EffectivePermissions::current($locationId);
            $role = null;
        } else {
            ['permissions' => $permissions, 'role' => $role] = EffectivePermissions::for($user, $locationId);
        }

        $userData['permissions'] = $permissions;
        $userData['role'] = $role;
        $userData['primary_location'] = null;
        // The Profile page's password hint asks for the length the server checks.
        $userData['password_min_length'] = app(PasswordPolicy::class)->minLength();
        // Profile and the avatar menu say whether sign-in asks for an authenticator app's code.
        $userData['has_two_factor'] = $user->hasTwoFactor();
        // whether this organization asks everyone to use an authenticator app: the phone then offers no way to stop
        $userData['require_2fa'] = (bool) SettingsModel::getSetting('require_2fa', false);
        // the setup step comes before anything else in this organization (an emailed code does not count)
        // (never while View as is open: the admin viewing did their own step)
        $userData['two_step_owed'] = app(PreviewedAccess::class)->current() === null && app(TwoStepOwed::class)->for($user, $user->currentAccessToken());
        $userData['has_push_device'] = UserDeviceTokensModel::where('user_id', $user->id)->where('is_active', true)->exists();
        // which features a product has switched on (config/modules.php): the web hides the rest
        $userData['features'] = array_map(fn ($on) => (bool) $on, (array) config('modules.switches', []));
        // the actions that wait for approval for this user here: their buttons say "Request to …"
        $userData['waits_for_approval'] = app(ActionApprovals::class)->waiting();
        // the language they chose (null: none) and the product's, each named in its own words, for the language menu
        $userData['language'] = Languages::has($user->language) ? $user->language : null;
        $userData['languages'] = array_map(fn (string $code) => ['code' => $code, 'name' => Languages::name($code)], Languages::codes());
        $userData['view_as'] = $preview->current();
        // whom they act as now (empty when acting-as is off), for the banner
        $userData['acting_as'] = app(DelegatedRights::class)->summary($user, CurrentOrganization::instance()->id());

        return $userData;
    }
}
