<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

/**
 * a record that opens delegations (a leave): they count only while it still holds (the leave is still approved),
 * and end when it is deleted (use IsDelegationSource for that).
 */
interface DelegationSource
{
    /** Whether the delegations it opened still count (a leave: still approved). */
    public function stillHolds(): bool;

    /** What the delegation shows as its reason, beside the source ("Leave 3–5 Dec"). */
    public function delegationLabel(): string;
}
