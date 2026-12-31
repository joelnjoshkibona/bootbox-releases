<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;

/**
 * Starts setting up an authenticator app: a new secret, saved but not confirmed, and the otpauth link the app scans as a
 * QR code. Until the first code confirms it, sign-in keeps asking for the emailed code.
 */
class TwoFactorStartService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        if ($user->hasTwoFactor()) {
            throw new ApplicationException(__('An authenticator app is already set up. Turn it off first to set up another.'));
        }

        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        $url = $google2fa->getQRCodeUrl(config('app.name'), $user->email ?: ($user->username ?: $user->phone ?: (string) $user->id), $secret);

        return $this->ok([
            'secret' => $secret,
            'otpauth_url' => $url,
            // the QR code the app scans, as an SVG data URL, so the web needs no QR library
            'qr_svg' => (new SvgWriter)->write(new QrCode($url, size: 220, margin: 8))->getDataUri(),
        ]);
    }
}
