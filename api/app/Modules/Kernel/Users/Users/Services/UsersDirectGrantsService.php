<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Logs\Jobs\SaveActivityLog;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\RequestContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Direct grants: a permission given to ONE user ("give only this user") lives in
 * granted_permissions on their primary user_locations row in the organization. The reason is
 * written into the audit-log entry. POST /users/{uuid}/direct-grants, DELETE .../{permission}.
 */
class UsersDirectGrantsService
{
    /** @return array{granted_permissions: string[]} the user's direct grants after the change */
    public function grant(string $userUuid, array $data): array
    {
        $valid = validator($data, [
            'permission' => ['required', 'string', 'exists:permissions,name'],
            'reason' => ['nullable', 'string', 'max:300'],
        ])->validate();
        $permission = $valid['permission'];

        $this->guardPlatformOnly($permission);
        $this->guardActorHolds($permission);

        return DB::transaction(function () use ($userUuid, $permission, $valid) {
            $row = $this->primaryRow($userUuid);
            $granted = (array) ($row->granted_permissions ?? []);
            $denied = array_values(array_diff((array) ($row->denied_permissions ?? []), [$permission]));
            if (! in_array($permission, $granted, true)) {
                $granted[] = $permission;
            }

            $this->save($row, $granted, $denied, 'Direct grant '.$permission.(($valid['reason'] ?? '') !== '' ? ' - '.$valid['reason'] : ''));

            return ['granted_permissions' => array_values($granted)];
        });
    }

    /** @return array{granted_permissions: string[]} */
    public function revoke(string $userUuid, string $permission): array
    {
        return DB::transaction(function () use ($userUuid, $permission) {
            $row = $this->primaryRow($userUuid);
            $granted = array_values(array_diff((array) ($row->granted_permissions ?? []), [$permission]));
            $this->save($row, $granted, (array) ($row->denied_permissions ?? []), 'Direct grant removed '.$permission);

            return ['granted_permissions' => $granted];
        });
    }

    /** The user's primary assignment in the current organization; a stranger is simply not found. */
    private function primaryRow(string $userUuid): UserLocationsModel
    {
        $organizationId = (int) CurrentOrganization::instance()->id();
        $user = UsersInOrganization::reachable()->where('uuid', $userUuid)->firstOrFail();

        return Organizations::assignments($user, $organizationId)->orderByDesc('is_primary')->orderBy('created_at')->firstOrFail();
    }

    private function save(UserLocationsModel $row, array $granted, array $denied, string $message): void
    {
        $old = $row->toArray();
        // One audit entry that carries the reason, instead of the model's own bare "update".
        UserLocationsModel::withoutEvents(function () use ($row, $granted, $denied) {
            $row->forceFill(['granted_permissions' => array_values($granted), 'denied_permissions' => array_values($denied), 'updated_by_id' => Auth::id()])->save();
        });
        SaveActivityLog::dispatch([
            'request_id' => request()->header('X-Request-ID') ?? hrtime(true),
            'event_sequence' => RequestContext::nextSequence(),
            'occurred_at' => RequestContext::getOccurredAt(),
            'module' => class_basename($row),
            'action' => 'update',
            'message' => $message,
            'type' => 'SYS_LOG',
            'old_data' => json_encode($old),
            'new_data' => json_encode($row->fresh()->toArray()),
            'user_id' => Auth::id() ?? UsersModel::SYSTEM,
        ]);
        app(EffectivePermissionService::class)->bump();
    }

    /** platform permissions (Menu Management) are never given to an organization's users. */
    private function guardPlatformOnly(string $permission): void
    {
        $module = PermissionsModel::query()->where('name', $permission)->value('module');
        if (in_array($module, MainRoles::platformOnlyModules(), true)) {
            throw ValidationException::withMessages(['permission' => [__('This permission is held by the platform only.')]]);
        }
    }

    /** Nobody can hand out a permission they do not hold themselves. */
    private function guardActorHolds(string $permission): void
    {
        $actor = Auth::user();
        if ($actor && ! EffectivePermissionService::instance()->allows($actor, $permission)) {
            throw ValidationException::withMessages(['permission' => [__('You cannot give a permission you do not hold.')]]);
        }
    }
}
