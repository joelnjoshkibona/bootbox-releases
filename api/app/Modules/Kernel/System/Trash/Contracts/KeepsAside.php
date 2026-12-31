<?php

namespace App\Modules\Kernel\System\Trash\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * What a module whose records are kept aside adds to the plain case (the record, and the rows that point at it):
 * named in its module.json as `"trash": { "keeps": "aside", "keeper": "<class>" }`.
 */
interface KeepsAside
{
    /**
     * More rows that leave with the record, beyond the declared ones (rows two steps away). They are copied, deleted
     * before the record, and written back with it.
     *
     * @return array<string, list<array<string, mixed>>> table => rows, each row as the table holds it, with its `id`
     */
    public function leaving(Model $record): array;

    /**
     * Called once the record and its rows are back, in the same save: put right what the delete changed elsewhere
     * (a figure, a counter). Throw an ApplicationException to refuse the restore with a reason.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, list<array<string, mixed>>>  $with
     */
    public function back(array $record, array $with): void;
}
