<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

use Illuminate\Database\Eloquent\Model;

/** a DelegationSource's delegations end when it is deleted. */
trait IsDelegationSource
{
    public static function bootIsDelegationSource(): void
    {
        static::deleted(fn (Model $source) => Delegations::endFor($source));
    }
}
