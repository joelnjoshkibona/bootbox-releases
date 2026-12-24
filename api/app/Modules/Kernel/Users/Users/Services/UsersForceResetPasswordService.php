<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\Operations\ForceResetPassword;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UsersForceResetPasswordService
{
    public function execute(array $params): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $result = $this->process($validParams);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator($params, [
            'uuid' => 'required|string|exists:users,uuid',
            // who asked: an administrator (the default), or the user from a sign-in email ("It wasn't me")
            'reason' => 'nullable|in:admin,not_me',
        ])->validate();
    }

    protected function process(array $params): array
    {
        $user = UsersModel::where('uuid', $params['uuid'])->firstOrFail();
        // an administrator's link is within the rules, and may wait for approval; a user's own "It wasn't me" and the
        // platform's own work (nobody signed in) ask nobody
        if (($params['reason'] ?? 'admin') === 'admin' && Auth::id() !== null) {
            if (($why = app(UsersResetLink::class)->refusal($user)) !== null) {
                return Helpers::error($why, 422, ['user' => [$why]]);
            }
            if (ActionGate::holds('Users', ForceResetPassword::KEY, $user)) {
                $answer = ActionGate::refusal();
                $answer['data'] += ['action' => 'Users.'.ForceResetPassword::KEY, 'subject_type' => 'Users', 'subject_id' => $user->uuid];

                return $answer;
            }
        }

        // the user waits for a new password: the old one stops working, and every session ends (UsersObserver)
        $user->update([
            'status_id' => StatusesModel::PENDING,
            'password_set_at' => null,
        ]);

        // a newer link cancels the older one
        ForcePasswordResetModel::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['deleted_at' => now()]);

        // only the token's hash is kept; the token itself goes in the email
        $rawToken = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);

        ForcePasswordResetModel::create([
            'id' => Str::uuid(),
            'user_id' => $user->id,
            'token_hash' => $tokenHash,
            'expires_at' => now()->addDays(7),
            'created_by_id' => Auth::id() ?? UsersModel::SYSTEM,
        ]);

        $frontendUrl = SettingsModel::getSetting('frontend_url', 'http://localhost:5173');
        $resetUrl = rtrim($frontendUrl, '/').'/new-password?token='.$rawToken;

        try {
            app(NotificationDispatchService::class)->dispatch($user->id, 'user.force_password_reset', [
                'name' => $user->name,
                'email' => $user->email,
                'reset_url' => $resetUrl,
                'reason' => $params['reason'] ?? 'admin',
                'min_length' => app(PasswordPolicy::class)->minLength(),
                'app_name' => config('app.name'),
                'action_url' => '/new-password?token='.$rawToken,
                'action_label' => 'Reset Password',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to send force-reset email for user #'.$user->id.': '.$e->getMessage());
        }

        return Helpers::success(null, __('users.resetLink.sent', ['email' => (string) $user->email]));
    }
}
