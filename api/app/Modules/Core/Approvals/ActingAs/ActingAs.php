<?php

namespace App\Modules\Core\Approvals\ActingAs;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\ApprovalDelegations\Delegations;
use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Str;

/**
 * who a user acts as now, the one decision point. Off unless config acting_as.enabled. A delegation counts
 * while it is accepted, covers every request type, is inside its dates, its source still holds and it was opened to act.
 * Worked out per request (scoped: a delegation starts and ends at midnight with no event), never from a cache. It does not
 * chain: while the delegator's own permissions or locations are read, nobody borrows (own()). Fails closed.
 */
final class ActingAs implements DelegatedRights
{
    /** @var array<int, list<array{user: UsersModel, delegation: ApprovalDelegationsModel}>> per delegate id */
    private array $memo = [];

    /** @var array<int, true> delegators whose borrowed rights this request used (for the audit) */
    private array $used = [];

    private int $own = 0;

    public static function instance(): self
    {
        return app(self::class);
    }

    public static function enabled(): bool
    {
        return (bool) config('acting_as.enabled', false);
    }

    /**
     * Whom $user acts as now, optionally only in one organization.
     *
     * @return list<array{user: UsersModel, delegation: ApprovalDelegationsModel}>
     */
    public function for(UsersModel $user, ?int $organizationId = null): array
    {
        if (! self::enabled() || $this->own > 0) {
            return [];
        }
        try {
            $all = $this->memo[(int) $user->id] ??= $this->resolve($user);
        } catch (\Throwable $e) {
            report($e);

            return []; // fails closed: nobody

        }

        return $organizationId === null ? $all : array_values(array_filter($all, fn ($a) => (int) $a['delegation']->organization_id === $organizationId));
    }

    /** Runs $fn with no borrowing (reading a delegator's own rights: no chaining). */
    public function own(callable $fn): mixed
    {
        $this->own++;
        try {
            return $fn();
        } finally {
            $this->own--;
        }
    }

    /** Whether a permission may pass to a delegate. */
    public function passes(string $name): bool
    {
        if (MainRoles::isPlatformOnly($name)) {
            return false;
        }
        foreach ((array) config('acting_as.never_passed', []) as $pattern) {
            if (Str::is($pattern, $name)) {
                return false;
            }
        }

        return true;
    }

    public function summary(UsersModel $user, ?int $organizationId = null): array
    {
        return array_map(fn (array $a) => [
            'uuid' => $a['user']->uuid,
            'name' => $a['user']->name,
            'until' => $a['delegation']->valid_to?->toDateString(),
            'reason' => $a['delegation']->reason,
        ], $this->for($user, $organizationId));
    }

    /** The gate let something through on $delegatorId's rights alone: the audit records it as done on their behalf. */
    public function markUsed(int $delegatorId): void
    {
        $this->used[$delegatorId] = true;
    }

    /** Who this request acted on behalf of (the first whose rights it used), or null. */
    public function usedFor(): ?int
    {
        return $this->used === [] ? null : (int) array_key_first($this->used);
    }

    /** @return list<array{user: UsersModel, delegation: ApprovalDelegationsModel}> */
    private function resolve(UsersModel $user): array
    {
        $today = now()->toDateString();
        $rows = ApprovalDelegationsModel::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('delegate_user_id', $user->id)->where('acting_as', true)
            ->whereIn('status', ApprovalDelegationsModel::COUNTING)
            ->whereDate('valid_from', '<=', $today)->whereDate('valid_to', '>=', $today)
            ->whereDoesntHave('requestTypes') // covers every request type
            ->orderBy('id')->get();
        $out = [];
        foreach ($rows as $d) {
            if ((int) $d->delegator_user_id === (int) $user->id || (string) $d->delegator_user_id === UsersModel::DEVELOPER || ! Delegations::sourceHolds($d)) {
                continue;
            }
            $delegator = UsersModel::query()->find($d->delegator_user_id);
            if ($delegator !== null) {
                $out[] = ['user' => $delegator, 'delegation' => $d];
            }
        }

        return $out;
    }
}
