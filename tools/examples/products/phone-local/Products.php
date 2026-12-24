<?php

namespace App\Local\Modules;

use App\Local\LocalModule;

/**
 * Products on the phone: the rules a save must pass here, the same as the API's generated services start with.
 * In sync mode the server checks the change again when it arrives; keep the two alike.
 */
class Products implements LocalModule
{
    /** The column a record is named by: the Sync page names a waiting change by it. */
    public const LABEL = 'name';

    public function rules(string $op): array
    {
        return [
            'name' => [$op === 'create' ? 'required' : 'sometimes', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:40'],
            'price' => [$op === 'create' ? 'required' : 'sometimes', 'numeric'],
        ];
    }

    public function saving(array $record, string $op): array
    {
        return $record;
    }
}
