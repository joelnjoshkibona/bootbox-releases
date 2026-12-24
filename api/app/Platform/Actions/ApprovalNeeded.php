<?php

namespace App\Platform\Actions;

use App\Platform\Support\ApplicationException;

/** The action waits for an approval: it is asked for on the record (POST /approvals/gate/requests), answered 409. */
class ApprovalNeeded extends ApplicationException
{
    public const MESSAGE = 'This needs approval: ask for it on the record.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE, ['approval' => true]);
    }
}
