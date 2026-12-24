<?php

namespace App\Local\Modules;

use App\Local\LineTotals;
use App\Local\LocalModule;

/**
 * Quotes on the phone: the rules a save must pass here, the same as the API's generated services start with.
 * In sync mode the server checks the change again when it arrives; keep the two alike.
 */
class Quotes implements LocalModule
{
    /** The column a record is named by: the Sync page names a waiting change by it. */
    public const LABEL = 'customer';

    public function rules(string $op): array
    {
        return [
            'customer' => [$op === 'create' ? 'required' : 'sometimes', 'string', 'max:160'],
            'quote_status_id' => ['nullable', 'integer'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => [$op === 'create' ? 'required' : 'sometimes', 'array'],
        ];
    }

    public function saving(array $record, string $op): array
    {
        return LineTotals::apply($record, false);
    }
}
