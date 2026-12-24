<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Core\Access\ViewAs\ImpersonationSessionsModel;
use App\Modules\Core\Access\ViewAs\ViewAsPresenter;
use App\Modules\Core\Access\ViewAs\ViewAsRoles;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\Jobs\SaveActivityLog;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\RequestContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * POST /view-as/start: opens a read-only session on the admin's current token,
 * as a real user of the organization or as a role preview. A token has one open session:
 * starting again closes the previous one.
 */
class ViewAsStartService
{
    public function execute(array $data): array
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'mode' => ['required', Rule::in([ImpersonationSessionsModel::MODE_USER, ImpersonationSessionsModel::MODE_ROLE])],
            'user_uuid' => ['required_if:mode,user', 'nullable', 'uuid'],
            'main_role' => ['required_if:mode,role', 'nullable', Rule::in(ViewAsRoles::previewable())],
            'role_uuid' => ['nullable', 'uuid', 'exists_in_org:roles,uuid'],
            'location_uuid' => ['nullable', 'uuid', 'exists_in_org:locations,uuid'],
            'reason' => ['nullable', 'string', 'max:255'],
        ])->validate();
    }

    public function process(array $data): array
    {
        /** @var UsersModel $admin */
        $admin = Auth::user();
        $token = $admin->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            throw ValidationException::withMessages(['token' => [__('messages.view_as_needs_token')]]);
        }

        $organizationId = (int) CurrentOrganization::instance()->id();
        $location = ! empty($data['location_uuid']) ? LocationsModel::where('uuid', $data['location_uuid'])->first() : null;

        $attributes = $data['mode'] === ImpersonationSessionsModel::MODE_USER
            ? $this->userAttributes($admin, $data, $organizationId)
            : $this->roleAttributes($data);

        // One open session per token.
        ImpersonationSessionsModel::withoutGlobalScopes()->where('token_id', $token->id)->whereNull('ended_at')->update(['ended_at' => now()]);

        $session = ImpersonationSessionsModel::create($attributes + [
            'organization_id' => $organizationId,
            'admin_user_id' => $admin->id,
            'token_id' => $token->id,
            'mode' => $data['mode'],
            'location_id' => $location?->id,
            'reason' => $data['reason'] ?? null,
            'ip' => request()->ip(),
            'started_at' => now(),
        ]);

        $current = ViewAsPresenter::current($session);
        $this->log('start', $admin, $session, __('messages.view_as_log_start', ['name' => $current['name']]));

        return $current;
    }

    private function userAttributes(UsersModel $admin, array $data, int $organizationId): array
    {
        $viewed = UsersModel::where('uuid', $data['user_uuid'])->first();

        if (! $viewed || ! Organizations::hasUser($viewed, $organizationId)) {
            throw ValidationException::withMessages(['user_uuid' => [__('messages.view_as_not_in_organization')]]);
        }
        if ($viewed->id === $admin->id) {
            throw ValidationException::withMessages(['user_uuid' => [__('messages.view_as_not_yourself')]]);
        }
        if ((string) $viewed->id === UsersModel::DEVELOPER) {
            throw ValidationException::withMessages(['user_uuid' => [__('messages.view_as_not_developer')]]);
        }

        return ['viewed_user_id' => $viewed->id];
    }

    private function roleAttributes(array $data): array
    {
        $custom = null;
        if (! empty($data['role_uuid'])) {
            $custom = RolesModel::where('uuid', $data['role_uuid'])->where('role_type', 'custom')->first();
            if (! $custom) {
                throw ValidationException::withMessages(['role_uuid' => [__('messages.view_as_not_custom_role')]]);
            }
        }

        return ['viewed_main_role' => $data['main_role'], 'viewed_role_id' => $custom?->id];
    }

    /** The audit trail: who started or left, whom they viewed. */
    public function log(string $action, UsersModel $admin, ImpersonationSessionsModel $session, string $message): void
    {
        SaveActivityLog::dispatch([
            'request_id' => request()->header('X-Request-ID') ?? hrtime(true),
            'event_sequence' => RequestContext::nextSequence(),
            'occurred_at' => RequestContext::getOccurredAt(),
            'module' => 'ViewAs',
            'action' => $action,
            'message' => $message,
            'type' => 'INFO',
            'new_data' => json_encode($session->only(['id', 'mode', 'viewed_user_id', 'viewed_main_role', 'viewed_role_id', 'location_id', 'organization_id', 'started_at', 'ended_at'])),
            'user_id' => $admin->id,
            'organization_id' => $session->organization_id,
        ]);
    }
}
