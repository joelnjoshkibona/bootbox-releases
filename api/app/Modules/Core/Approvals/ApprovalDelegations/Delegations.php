<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * delegations a module opens (approving a leave asks the cover to stand in), and the one place that says whether a
 * delegation counts. Opening one never fails the module's action: what it cannot open it reports and skips. Opened inside
 * an action run, it is a journaled create: reversing the action removes it.
 */
final class Delegations
{
    /**
     * Asks $delegate to stand in for $delegator from $from to $to (dates), for every request type, named by $source.
     * $actingAs: the delegate may also act as the delegator (only where the product turns acting-as on).
     */
    public static function open(int $delegator, int $delegate, string $from, string $to, ?Model $source = null, bool $actingAs = false, ?string $reason = null): ?ApprovalDelegationsModel
    {
        try {
            if ($delegator === $delegate || $to < $from || ! self::sameOrganization($delegator, $delegate)) {
                report(new \RuntimeException("A delegation from user {$delegator} to {$delegate} ({$from}–{$to}) was not opened: they must be two users of this organization, and it must end after it starts."));

                return null;
            }
            $delegation = ApprovalDelegationsModel::query()->create([
                'delegator_user_id' => $delegator,
                'delegate_user_id' => $delegate,
                'valid_from' => $from,
                'valid_to' => $to,
                'reason' => $reason ?? ($source instanceof DelegationSource ? $source->delegationLabel() : null),
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'acting_as' => $actingAs,
                'status' => ApprovalDelegationsModel::STATUS_REQUESTED,
                'created_by_id' => Auth::id() ?? $delegator,
            ])->refresh(); // its uuid is the database's default
            self::tell($delegate, 'delegation.requested', $delegation);

            return $delegation;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Ends the delegations $source opened (it was deleted, or no longer holds for good). */
    public static function endFor(Model $source): void
    {
        $yesterday = now()->subDay()->toDateString();
        ApprovalDelegationsModel::query()->withoutGlobalScopes()
            ->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->whereIn('status', [ApprovalDelegationsModel::STATUS_REQUESTED, ...ApprovalDelegationsModel::COUNTING])
            ->get()
            ->each(fn (ApprovalDelegationsModel $d) => $d->update([
                'status' => ApprovalDelegationsModel::STATUS_ENDED,
                'valid_to' => max($yesterday, $d->valid_from?->toDateString() ?? $yesterday),
            ]));
    }

    /** Whether it counts today: accepted (or legacy active), inside its dates, and its source (if any) still holds. */
    public static function counts(ApprovalDelegationsModel $d, ?string $today = null): bool
    {
        $today ??= now()->toDateString();

        return in_array($d->status, ApprovalDelegationsModel::COUNTING, true)
            && $d->valid_from?->toDateString() <= $today && $d->valid_to?->toDateString() >= $today
            && self::sourceHolds($d);
    }

    public static function sourceHolds(ApprovalDelegationsModel $d): bool
    {
        if ($d->source_type === null) {
            return true;
        }
        $source = $d->source()->withoutGlobalScopes()->first();

        return $source instanceof DelegationSource && $source->stillHolds();
    }

    /** @param Collection<int, ApprovalDelegationsModel> $rows the ones whose source still holds */
    public static function holding(Collection $rows): Collection
    {
        return $rows->filter(fn (ApprovalDelegationsModel $d) => self::sourceHolds($d))->values();
    }

    /** An in-app notice (delegation.requested to the delegate, delegation.answered to the delegator); never fails. */
    public static function tell(int $userId, string $event, ApprovalDelegationsModel $d): void
    {
        try {
            $name = fn (int $id) => (string) UsersModel::query()->whereKey($id)->value('name');
            app(NotificationDispatchService::class)->dispatch($userId, $event, [
                'from' => $name((int) $d->delegator_user_id),
                'to' => $name((int) $d->delegate_user_id),
                'starts' => Carbon::parse($d->valid_from)->format('j M'),
                'ends' => Carbon::parse($d->valid_to)->format('j M'),
                'answer' => $d->status,
                'reason' => $d->reason,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function sameOrganization(int $a, int $b): bool
    {
        $org = (int) CurrentOrganization::instance()->id();
        foreach ([$a, $b] as $id) {
            $user = UsersModel::query()->find($id);
            if (! $user || ! Organizations::assignments($user, $org)->exists()) {
                return false;
            }
        }

        return true;
    }
}
