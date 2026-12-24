<?php

namespace App\Platform\Services;

/**
 * Where an import goes once it is checked. The bound implementation imports the kept file in the background as the
 * user who asked, with its own page (rows imported, updated, skipped and wrong, each with why, and the rows that did
 * not go in as a file) and a notification when it is done. Nothing bound (the module that keeps runs is switched
 * off): the file is imported at once.
 */
interface ImportRuns
{
    /**
     * Starts a run that imports the kept file $token into $module as $plan says, and returns it as its page reads it.
     *
     * @param  array{mapping: array, values: array, context: array, exists: string, wrong: string, approved?: list<string>}  $plan  approved: the actions a request approved for it
     * @param  ?string  $permission  the permission the import asks for: checked again when the run is made
     * @return array<string, mixed>
     */
    public function start(string $module, string $token, array $plan, ?string $permission): array;

    /**
     * What came of a run, for a page that shows it to someone who cannot open the run itself; null when it is gone.
     *
     * @return ?array{status: string, done: int, not_done: int, error: ?string}
     */
    public function outcome(string $uuid): ?array;
}
