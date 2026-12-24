<?php

namespace App\Platform\Models\Concerns;

use App\Platform\Actions\ActionJournal;
use Illuminate\Database\Eloquent\Model;

/**
 * a model's writes during an action run are noted in its journal (ActionJournal), with the changed values from
 * before, so a reverse action can undo them. Outside a run it does nothing. On every BaseModel, and on Users.
 */
trait JournalsActions
{
    public static function bootJournalsActions(): void
    {
        static::created(fn (Model $m) => ActionJournal::note($m, 'created', []));
        static::updated(function (Model $m) {
            $before = array_intersect_key($m->getRawOriginal(), $m->getChanges());
            ActionJournal::note($m, 'updated', $before);
        });
        // a hard delete keeps the whole row, so it can be put back; a soft delete is restored
        static::deleted(fn (Model $m) => ActionJournal::note($m, 'deleted', $m->getRawOriginal()));
    }
}
