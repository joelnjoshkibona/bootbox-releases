<?php

namespace App\Platform\Forms;

use Illuminate\Database\Eloquent\Model;

/**
 * Fields one module adds to another module's records, so the other module never names it: a module declares the
 * class in its module.json, `"record_fields": { "Locations": "App\\Modules\\...\\WardsLocationFields" }`, and the
 * record's create, edit and view services ask DeclaredFields. A switched-off module adds nothing.
 */
interface RecordFields
{
    /** @return array<string, array> validation rules for the fields this adds, on create and edit */
    public function rules(): array;

    /** The validated data before it is saved ($current is null on create); a key absent from it stays absent. */
    public function resolve(array $valid, ?Model $current): array;

    /** @return array<string, mixed> what the record page gets of these fields, added to the record's view */
    public function view(Model $model): array;
}
