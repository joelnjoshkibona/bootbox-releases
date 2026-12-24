<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Platform\Support\ApplicationException;

/**
 * Thrown by an action's onRequestApproved() when it no longer applies: the record is gone, in use, or has moved on. The
 * request stays approved and keeps the message as why it was not run; whatever the action had begun is undone.
 */
class ActionNotRun extends ApplicationException
{
    public const GONE = 'The record is already gone.';
}
