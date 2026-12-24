<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/**
 * A RecordOperation that sets something chosen by the user (a user's main role). The service that does it hands the
 * checked values over with ActionApprovals::save(), so the request keeps them and shows what changes. Once approved,
 * run() gets them, signed in as the user who asked, whose rules are asked again; nothing newer is overwritten.
 */
interface KeepsValues
{
    /** @return array<string, scalar|null> what the values would replace, as it is now */
    public function now(Model $record): array;
}
