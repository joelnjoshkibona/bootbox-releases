<?php

namespace App\Platform\Services;

/**
 * where a big batch goes. A bulk action over All that match, or over more than 100 rows, is handed to the
 * bound implementation, which runs it in the background as the user who asked, with its own page and a
 * notification when it is done. Nothing bound (the module that keeps runs is switched off): the rows are done at once,
 * up to the list's cap.
 */
interface BulkRuns
{
    /**
     * Starts a run over exactly $ids (fixed now) and returns it as its page reads it.
     *
     * @param  class-string  $listService  the list service whose bulk action it is
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $context  the action's own input
     * @param  array{mode?: string, label?: ?string, approved?: list<string>}  $about  what the user asked for, for the run's title, and the actions a request approved for it
     * @return array<string, mixed>
     */
    public function start(string $listService, string $action, array $ids, array $context, array $about = []): array;

    /**
     * What came of a run, for a page that shows it to someone who cannot open the run itself; null when it is gone.
     *
     * @return ?array{status: string, done: int, not_done: int, error: ?string}
     */
    public function outcome(string $uuid): ?array;
}
