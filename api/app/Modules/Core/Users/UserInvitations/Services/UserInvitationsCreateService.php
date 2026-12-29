<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\Mail\UserInvitationMail;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserInvitationsCreateService
{
    public function execute(int $userId): array
    {
        DB::beginTransaction();
        try {
            $result = $this->process($userId);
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

    protected function process(int $userId): array
    {
        // Soft-delete / mark consumed any existing unconsumed invitations for this user
        UserInvitationsModel::where('user_id', $userId)
            ->whereNull('consumed_at')
            ->update(['deleted_at' => now()]);

        // Generate token
        $rawToken = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);

        // Create invitation; it remembers the organization it invites to, for the Accept invitation page.
        $organizationId = CurrentOrganization::instance()->id();
        $invitation = UserInvitationsModel::create([
            'id' => Str::uuid(),
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'token_hash' => $tokenHash,
            'expires_at' => now()->addDays(7),
            'created_by_id' => Auth::id() ?? UsersModel::SYSTEM,
        ]);

        // Load user
        $user = UsersModel::find($userId);

        // Build invitation URL from Settings (env-backed, admin-editable)
        $frontendUrl = SettingsModel::getSetting('frontend_url', 'http://localhost:5173');
        $invitation_url = rtrim($frontendUrl, '/').'/accept-invitation?token='.$rawToken;

        // an email goes straight to the address (encrypted on the queue), so the raw token never sits in a
        // notifications row. A phone invite keeps the notification pipeline (SMS when a sender is configured).
        try {
            if ($user->email) {
                $organization = $organizationId ? Organizations::find($organizationId) : null;
                $locale = Languages::pick((string) SettingsModel::getSetting('language', Languages::main()));
                Mail::to($user->email)->queue(
                    (new UserInvitationMail($invitation_url, $organization?->name ?? (string) config('app.name'), Auth::user()?->name))->locale($locale)
                );
            } else {
                app(NotificationDispatchService::class)->dispatch($userId, 'user.registered', [
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'invitation_url' => $invitation_url,
                    'app_name' => config('app.name'),
                    'action_url' => '/accept-invitation?token='.$rawToken,
                    'action_label' => 'Activate Account',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to send invitation for user #'.$userId.': '.$e->getMessage());
        }

        return Helpers::success(['invitation_id' => $invitation->id, 'invitation_url' => $invitation_url], __('auth.invitation_sent'));
    }
}
