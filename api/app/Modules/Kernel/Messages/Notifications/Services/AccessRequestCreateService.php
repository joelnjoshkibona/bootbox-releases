<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * POST /access-requests: the No access page's "Request access". Sends an in-app
 * notification to every Owner and Admin of the current organization (main role on their primary
 * row there) naming the user, the permission and the page. One per user and permission per
 * day: a repeat returns the earlier request and sends nothing. Email, SMS and push come with
 */
class AccessRequestCreateService
{
    public const SOURCE_TYPE = 'access_request';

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
            'permission' => ['required', 'string', 'max:120', 'exists:permissions,name'],
            'page' => ['nullable', 'string', 'max:120'],
        ])->validate();
    }

    /** @return array{requested: bool, requested_at: string, already: bool} */
    public function process(array $data): array
    {
        /** @var UsersModel $requester */
        $requester = Auth::user();
        $organizationId = (int) CurrentOrganization::instance()->id();

        $earlier = NotificationsModel::query()
            ->where('source_type', self::SOURCE_TYPE)->where('source_id', $requester->id)
            ->where('location_id', $organizationId)->where('data->permission', $data['permission'])
            ->where('created_at', '>=', now()->startOfDay())
            ->orderBy('created_at')->first();

        if ($earlier) {
            return ['requested' => true, 'requested_at' => $earlier->created_at->toIso8601String(), 'already' => true];
        }

        $permission = PermissionsModel::where('name', $data['permission'])->first();
        $page = $data['page'] ?? null;
        $subject = __('messages.access_request_subject', ['name' => $requester->name]);
        $body = __('messages.access_request_body', ['name' => $requester->name, 'permission' => $permission->title, 'key' => $permission->name])
            .($page ? ' '.__('messages.access_request_page', ['page' => $page]) : '');
        $now = now();

        $first = null;
        foreach ($this->approvers($organizationId, $requester) as $recipientId) {
            $row = NotificationsModel::create([
                'recipient_user_id' => $recipientId,
                'channel' => 'inapp',
                'source_type' => self::SOURCE_TYPE,
                'source_id' => $requester->id,
                'location_id' => $organizationId,
                'subject' => $subject,
                'body_text' => $body,
                'data' => ['permission' => $permission->name, 'page' => $page, 'requester_uuid' => $requester->uuid, 'action_url' => 'users', 'needs_permission' => 'Users.view'],
                'status_id' => StatusesModel::ACTIVE, // in-app needs no delivery: it is there once it exists
                'dispatch_status' => 'sent',
                'queued_at' => $now,
                'sent_at' => $now,
                'attempt_count' => 0,
                'created_by_id' => $requester->id,
            ]);
            $first ??= $row;
        }

        // The stored time, so a repeat (which reads created_at back) reports exactly the same moment.
        return ['requested' => true, 'requested_at' => ($first?->created_at ?? $now)->toIso8601String(), 'already' => false];
    }

    /** @return int[] Owners and Admins of the organization (main role on the primary row), never the requester. */
    private function approvers(int $organizationId, UsersModel $requester): array
    {
        $mainRoleIds = array_filter([MainRoles::idFor(RolesModel::OWNER, $organizationId), MainRoles::idFor(RolesModel::ADMIN, $organizationId)]);

        return UserLocationsModel::query()
            ->whereIn('location_id', Organizations::locationIdsIn($organizationId))
            ->where('is_primary', true)->whereIn('role_id', $mainRoleIds)
            ->where('user_id', '!=', $requester->id)
            ->pluck('user_id')->unique()->values()->all();
    }
}
