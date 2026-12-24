<?php

namespace App\Modules\Kernel\Access\Auth\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * Rights a user holds for this request on someone else's behalf (a delegation that lets them act as its delegator).
 * The permission gate, a user's locations, whether they are in an organization, and the audit ask it. Without a feature that
 * grants them (Approvals' acting as), nobody acts for anyone: NoDelegatedRights.
 */
interface DelegatedRights
{
    /**
     * Whom $user acts as now, optionally only in one organization.
     *
     * @return list<array{user: UsersModel, delegation: mixed}>
     */
    public function for(UsersModel $user, ?int $organizationId = null): array;

    /** Runs $fn while nobody borrows (reading a delegator's own rights, so it never chains). */
    public function own(callable $fn): mixed;

    /** Whether a permission may pass to the one acting. */
    public function passes(string $name): bool;

    /** The gate let something through on $delegatorId's rights alone. */
    public function markUsed(int $delegatorId): void;

    /**
     * Whom $user acts as now, as the profile shows it (the banner).
     *
     * @return list<array{uuid: string, name: string, until: ?string, reason: ?string}>
     */
    public function summary(UsersModel $user, ?int $organizationId = null): array;

    /** Whom this request acted on behalf of (the first whose rights it used), or null: the audit records it. */
    public function usedFor(): ?int;
}
