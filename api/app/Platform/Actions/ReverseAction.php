<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/**
 * a reverse action's service ("reverses": "approve" in module.json): it undoes the last run of the action it
 * reverses on the record (ModuleActions::undo). Generated as is; the forward action's service may add reverse() for what
 * its journal cannot see.
 */
abstract class ReverseAction extends ModuleAction
{
    public function handle(Model $record, array $data): void
    {
        [$module, $key] = ModuleActions::keyOf(static::class);
        ModuleActions::undo($module, $key, $record);
    }
}
