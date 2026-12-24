<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/**
 * Many records whose action waits for approval, asked for as one: a batch on a list, or a file to import. The request
 * names them, is decided as a whole, and once approved is run in the background as the user who asked.
 */
final class PendingBatch
{
    /**
     * @param  list<string>  $keys  the actions that wait, asked for one after the other (a file that creates and changes)
     * @param  string  $label  what the request is called: "30 records", "stores.csv: 120 rows"
     * @param  list<array{label: string, note?: ?string, uuid?: string, id?: int}>  $rows  the records, or the file's rows
     * @param  list<array{label: string, reason: string}>  $leftOut  what was ticked and cannot be done
     * @param  list<string>  $permissions  what the user must still hold when it is run
     * @param  array{kind: string}  $run  how it is run: kind `bulk` (list_service, action, context, label) or `import` (token, plan, permission)
     * @param  ?Model  $sample  a record that waits, to find the workflow with; null for a file
     */
    public function __construct(
        public readonly string $module,
        public readonly array $keys,
        public readonly string $label,
        public readonly array $rows,
        public readonly array $leftOut,
        public readonly ?int $locationId,
        public readonly array $permissions,
        public readonly array $run,
        public readonly ?Model $sample = null,
    ) {}
}
