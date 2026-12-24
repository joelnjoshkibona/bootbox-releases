<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalActions;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalNotifier;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The approval workflows of an organization, one per action that can wait for approval (ApprovalActions). It starts with
 * those a product marked to start on; any other is made the first time the Owner switches it on. Either way it begins with
 * one step "The owner" (any 1 of the Owner main role), notifying in-app, push and SMS on all four events, reminding every
 * 24 hours up to 3 times, and is an ordinary workflow afterwards: the owner may edit it, and one that was deleted comes
 * back only when it is switched on again.
 */
class RequestTypesCatalog
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> code => [name, icon, effect (When approved), subject kind] */
    public static function types(): array
    {
        $out = [];
        foreach (ApprovalActions::all() as $class) {
            $action = ApprovalActions::make($class);
            $out[$action->requestTypeCode()] = [$action->name(), $action->icon(), $action->effect(), $action->subjectType()];
        }

        return $out;
    }

    public const STEP_NAME = 'The owner';

    public static function notifySettings(): array
    {
        return [
            'channels' => ['in_app', 'push', 'sms'],
            'events' => array_fill_keys(ApprovalNotifier::EVENTS, true),
            'remind_hours' => 24,
            'remind_max' => 3,
        ];
    }

    /**
     * Creates the organization's missing workflows that start on (by code, deleted ones included, so the call is idempotent and
     * a deleted workflow stays deleted). Call it inside the organization (CurrentOrganization::run).
     *
     * @return int how many were created
     */
    public static function ensure(): int
    {
        $organizationId = CurrentOrganization::instance()->id()
            ?? throw new \LogicException('Approval workflows are made inside an organization.');
        $have = RequestTypesModel::withoutGlobalScopes()->withTrashed()->where('organization_id', $organizationId)->pluck('code')->all();
        $made = 0;
        foreach (array_intersect_key(self::types(), array_flip(ApprovalActions::startOn())) as $code => $_) {
            if (in_array($code, $have, true)) {
                continue;
            }
            self::make($code);
            $made++;
        }

        return $made;
    }

    /** The organization's workflow for an action, made with the owner as its one step, or a deleted one brought back; on. */
    public static function make(string $code): RequestTypesModel
    {
        [$name, , $effect] = self::types()[$code];
        $ownerRoleId = MainRoles::sharedIdFor(RolesModel::OWNER)
            ?? throw new \LogicException('The Owner role is missing. Run the system seed first.');

        return DB::transaction(function () use ($code, $name, $effect, $ownerRoleId) {
            $deleted = RequestTypesModel::onlyTrashed()->where('code', $code)->first();
            $taken = RequestTypesModel::withTrashed()->where('name', $name)->whereKeyNot($deleted?->id ?? 0)->exists();
            $attributes = [
                // two modules may each have a "Close"
                'name' => $taken ? $name.' ('.Str::headline(Str::before($code, '.')).')' : $name,
                'description' => $effect,
                'scope' => RequestTypesModel::SCOPE_ALL,
                'requires_approval' => true,
                'notify_settings' => self::notifySettings(),
                'status_id' => StatusesModel::ACTIVE,
            ];
            if ($deleted) { // its code is taken, so it comes back, as new: its old approvers may be gone
                $deleted->restore();
                $deleted->update($attributes);
                RequestTypeStepsModel::query()->where('request_type_id', $deleted->id)->get()->each->delete();
            }
            $type = $deleted ?? RequestTypesModel::query()->create($attributes + ['code' => $code, 'created_by_id' => UsersModel::SYSTEM]);
            RequestTypeStepsModel::query()->create([
                'request_type_id' => $type->id,
                'step_no' => 1,
                'name' => self::STEP_NAME,
                'approver_role_ids' => [$ownerRoleId],
                'approver_permission_ids' => [],
                'approver_user_ids' => [],
                'approver_combinator' => RequestTypeStepsModel::COMBINATOR_OR,
                'required_approvals' => 1,
                'created_by_id' => UsersModel::SYSTEM,
            ]);

            return $type;
        });
    }

    /**
     * Gives every existing organization its workflows (idempotent).
     *
     * @return int how many organizations got at least one
     */
    public static function ensureEverywhere(): int
    {
        $count = 0;
        $current = CurrentOrganization::instance();
        foreach ($current->outside(fn () => Organizations::query()->orderBy('id')->get()) as $organization) {
            $count += $current->run($organization, fn () => self::ensure()) > 0 ? 1 : 0;
        }

        return $count;
    }
}
