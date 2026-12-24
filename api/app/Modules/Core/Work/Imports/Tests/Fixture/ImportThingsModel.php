<?php

namespace App\Modules\Core\Work\Imports\Tests\Fixture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A module's records, for the import tests only: a name (unique), a kind (a choice), an owner (a user) and a location. */
class ImportThingsModel extends Model
{
    protected $table = 'import_things';

    protected $guarded = [];

    /** As BaseModel has it: the tests say what is in reach. */
    public static function applyRecordScope(Builder $query): Builder
    {
        return $query;
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->uuid ??= (string) Str::uuid());
    }
}
