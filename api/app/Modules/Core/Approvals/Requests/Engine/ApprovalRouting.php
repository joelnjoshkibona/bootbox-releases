<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who approves a step, the one place it is worked out. A step's approvers are chips:
 *   main (main role key, org-wide), role (custom role, held at the request's location or an ancestor),
 *   perm (permission held at the request's location), user (a named user, org-wide),
 * combined with "or" (any chip) or "and" (every chip). The requester never approves their own request. Nobody
 * qualifying escalates to the owners and admins; fewer users than the step needs adds the Owner and the step needs
 * only as many approvals as users can give (a short step). Mirrors resolveStep / stepCapacity in parts_appr.js.
 *
 * Chips are stored on request_type_steps as id sets: main and custom roles in approver_role_ids (a main role by its
 * shared id, matched by key so an organization's own copy counts too), permissions in approver_permission_ids and
 * users in approver_user_ids.
 */
class ApprovalRouting
{
    /**
     * The step's approvers as chips, in the order the editor shows them.
     *
     * @return array<int, array{kind: string, id: string, label: string, ref: int|string}>
     */
    public static function approversOf(RequestTypeStepsModel|array $step, ApprovalRoster $roster): array
    {
        $get = fn (string $key) => array_map('intval', (array) (is_array($step) ? ($step[$key] ?? []) : $step->{$key}));
        $chips = [];

        foreach ($get('approver_role_ids') as $roleId) {
            $role = $roster->role($roleId);
            if (! $role) {
                continue;
            }
            $chips[] = $role->role_type === 'system'
                ? self::mainChip($role->key)
                : ['kind' => 'role', 'id' => $role->uuid, 'label' => $role->name, 'ref' => $role->id];
        }

        $names = PermissionsModel::query()->whereIn('id', $get('approver_permission_ids'))->pluck('name', 'id');
        foreach ($get('approver_permission_ids') as $permissionId) {
            if (isset($names[$permissionId])) {
                $chips[] = ['kind' => 'perm', 'id' => (string) $names[$permissionId], 'label' => __('Anyone with :permission', ['permission' => $names[$permissionId]]), 'ref' => (string) $names[$permissionId]];
            }
        }

        $users = DB::table('users')->whereIn('id', $get('approver_user_ids'))->get(['id', 'uuid', 'name'])->keyBy('id');
        foreach ($get('approver_user_ids') as $userId) {
            if ($user = $users->get($userId)) {
                $chips[] = ['kind' => 'user', 'id' => (string) $user->uuid, 'label' => (string) $user->name, 'ref' => (int) $user->id];
            }
        }

        return $chips;
    }

    /** @return array{kind: string, id: string, label: string, ref: string} */
    public static function mainChip(string $key): array
    {
        return ['kind' => 'main', 'id' => $key, 'label' => __(':role (main role)', ['role' => self::mainName($key)]), 'ref' => $key];
    }

    public static function mainName(string $key): string
    {
        return MainRoles::roles()[$key][0] ?? ucfirst($key);
    }

    /**
     * Client chips ({kind, id}) to the stored id sets. 422 under "$field" when a chip names nothing in the organization.
     *
     * @return array{chips: array, approver_role_ids: int[], approver_permission_ids: int[], approver_user_ids: int[]}
     */
    public static function storeApprovers(array $approvers, int $organizationId, string $field): array
    {
        $out = ['approver_role_ids' => [], 'approver_permission_ids' => [], 'approver_user_ids' => []];
        foreach ($approvers as $chip) {
            $kind = (string) ($chip['kind'] ?? '');
            $id = (string) ($chip['id'] ?? '');
            $found = match ($kind) {
                'main' => isset(MainRoles::roles()[$id]) ? MainRoles::sharedIdFor($id) : null,
                'role' => RolesModel::withoutGlobalScopes()->where('uuid', $id)->where('organization_id', $organizationId)->where('role_type', '!=', 'system')->whereNull('deleted_at')->value('id'),
                'perm' => PermissionsModel::query()->where('name', $id)->value('id'),
                'user' => DB::table('users')->where('uuid', $id)->whereNull('deleted_at')->value('id'),
                default => null,
            };
            if ($kind === 'user' && $found && ! Organizations::hasUser(UsersModel::find($found), $organizationId)) {
                $found = null;
            }
            if (! $found) {
                throw ValidationException::withMessages([$field => [__('Pick who approves from the list.')]]);
            }
            $key = match ($kind) {
                'main', 'role' => 'approver_role_ids',
                'perm' => 'approver_permission_ids',
                'user' => 'approver_user_ids',
            };
            if (! in_array((int) $found, $out[$key], true)) {
                $out[$key][] = (int) $found;
            }
        }

        return $out;
    }

    /**
     * Who can approve the step for a request at $locationId raised by $requesterId.
     *
     * @return array{users: array<int, array{id: int, uuid: string, name: string, why: string}>, escalated: bool, short: bool, need: int}
     */
    public static function resolve(array $chips, string $combinator, int $required, ApprovalRoster $roster, ?int $locationId, ?int $requesterId): array
    {
        $chain = $roster->chain($locationId);
        $approvers = [];
        foreach ($roster->active() as $m) {
            if ($m->id === $requesterId) {
                continue;
            }
            $why = self::match($m, $chips, $combinator, $roster, $chain, $locationId ?? $roster->organizationId);
            if ($why !== null) {
                $approvers[$m->id] = self::approverRow($m, $why);
            }
        }

        $escalated = false;
        if (! $approvers) {
            $escalated = true;
            foreach ($roster->active() as $m) {
                // an Admin the product gave no approvals to could not open the request
                $decides = $m->main === RolesModel::OWNER || ($m->main === RolesModel::ADMIN && in_array('Requests.act', $roster->permissionsOf($m->id, $roster->organizationId), true));
                if ($m->id !== $requesterId && $decides) {
                    $approvers[$m->id] = self::approverRow($m, 'Escalated: '.self::mainName($m->main));
                }
            }
        }

        $short = false;
        if (count($approvers) < $required) {
            $short = true;
            foreach (self::owners($roster, $requesterId) as $m) {
                $approvers[$m->id] ??= self::approverRow($m, 'Escalated: '.self::mainName(RolesModel::OWNER));
            }
        }

        return [
            'users' => array_values($approvers),
            'escalated' => $escalated,
            'short' => $short,
            'need' => min($required, max(1, count($approvers))),
        ];
    }

    /**
     * The setup rule for short approver steps: how many users could ever approve the step, anywhere in the organization. A step needing 2+
     * approvals needs at least required + 1 of them (the requester never approves their own request); otherwise 1.
     *
     * @return array{n: int, min: int, ok: bool}
     */
    public static function capacity(array $chips, string $combinator, int $required, ApprovalRoster $roster): array
    {
        $n = 0;
        foreach ($roster->active() as $m) {
            if (self::match($m, $chips, $combinator, $roster, null, null) !== null) {
                $n++;
            }
        }
        $min = $required > 1 ? $required + 1 : 1;

        return ['n' => $n, 'min' => $min, 'ok' => $chips !== [] && $n >= $min];
    }

    /** "Any 1: Owner (main role)" | "2 users: Owner (main role) or Admin (main role)" (+ " at Arusha Branch or above" with a custom role). */
    public static function rule(array $chips, string $combinator, int $required, ?string $locationName): string
    {
        $with = ['count' => $required, 'location' => $locationName, 'who' => implode($combinator === RequestTypeStepsModel::COMBINATOR_AND ? ' '.__('and').' ' : ' '.__('or').' ', array_column($chips, 'label'))];
        $anyRole = in_array('role', array_column($chips, 'kind'), true);

        return $anyRole && $locationName
            ? ($required > 1 ? __(':count users: :who at :location or above', $with) : __('Any 1: :who at :location or above', $with))
            : ($required > 1 ? __(':count users: :who', $with) : __('Any 1: :who', $with));
    }

    /** The active owners of the organization other than the requester (who an escalation or short step is sent to). */
    public static function owners(ApprovalRoster $roster, ?int $exceptId): array
    {
        return array_values(array_filter($roster->active(), fn ($m) => $m->main === RolesModel::OWNER && $m->id !== $exceptId));
    }

    /**
     * Why the user can approve (the first chip they match), or null. $chain null = anywhere in the organization.
     */
    private static function match(object $m, array $chips, string $combinator, ApprovalRoster $roster, ?array $chain, ?int $locationId): ?string
    {
        if (! $chips) {
            return null;
        }
        $whys = [];
        foreach ($chips as $chip) {
            $why = self::matchOne($m, $chip, $roster, $chain, $locationId);
            if ($combinator === RequestTypeStepsModel::COMBINATOR_AND && $why === null) {
                return null;
            }
            if ($why !== null) {
                $whys[] = $why;
            }
        }

        return $whys[0] ?? null;
    }

    private static function matchOne(object $m, array $chip, ApprovalRoster $roster, ?array $chain, ?int $locationId): ?string
    {
        switch ($chip['kind']) {
            case 'main':
                return $m->main === $chip['ref'] ? $chip['label'] : null;
            case 'user':
                return $m->id === (int) $chip['ref'] ? $chip['label'] : null;
            case 'perm':
                return in_array($chip['ref'], $roster->permissionsOf($m->id, $chain === null ? null : $locationId), true) ? $chip['label'] : null;
            case 'role':
                foreach ($m->rows as $row) {
                    if (($chain === null || in_array($row->location_id, $chain, true)) && in_array((int) $chip['ref'], $row->roles, true)) {
                        return $chip['label'].' at '.($roster->locationName($row->location_id) ?? '');
                    }
                }

                return null;
        }

        return null;
    }

    private static function approverRow(object $m, string $why): array
    {
        return ['id' => $m->id, 'uuid' => $m->uuid, 'name' => $m->name, 'why' => $why];
    }
}
