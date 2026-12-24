<?php

namespace App\Platform\Models\Concerns;

/**
 * columns the system fills with the signed-in user when a record is made (recorded by), never from a form. A model
 * lists them in FILLED_BY_USER; one already set (a seeder, an import) is kept.
 */
trait FillsSignedInUser
{
    protected static function bootFillsSignedInUser(): void
    {
        static::creating(function (self $model) {
            foreach (static::FILLED_BY_USER as $column) {
                $model->{$column} ??= auth()->id();
            }
        });
    }
}
