<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/** A create or an edit that passed its checks and may have to wait: what a request keeps of it, and what it shows. */
final class PendingSave
{
    /**
     * @param  Model  $record  the record, or for a create an unsaved one holding the values
     * @param  class-string  $service  the service that saves it
     * @param  array<string, mixed>  $input  the validated values
     * @param  array<string, scalar>  $params  the values the route set
     * @param  list<array{label: string, field: string, kind: string, was: mixed, now: mixed}>  $changes
     */
    public function __construct(
        public readonly string $module,
        public readonly string $key,
        public readonly Model $record,
        public readonly string $service,
        public readonly array $input,
        public readonly array $params,
        public readonly array $changes,
    ) {}

    public function creates(): bool
    {
        return $this->key === ModuleSaves::CREATE;
    }
}
