<?php

namespace App\Platform\Models\Concerns;

/**
 * a record's version, for sync. A new record is version 1; every save that changes it adds 1. A phone that edits
 * an older version gets a conflict instead of overwriting someone else's change (POST /sync/push).
 */
trait HasVersion
{
    public static function bootHasVersion(): void
    {
        static::creating(function ($model) {
            $model->version = $model->version ?: 1;
        });
        static::updating(function ($model) {
            if ($model->isDirty() && ! $model->isDirty('version')) {
                $model->version = (int) $model->getOriginal('version') + 1;
            }
        });
    }
}
