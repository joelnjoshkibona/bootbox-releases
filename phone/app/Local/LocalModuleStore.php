<?php

namespace App\Local;

/**
 * The way out of the generic store for a module that keeps its own table on the phone: app/Local/Modules/{Key}.php implements this, with
 * its migration in database/migrations. The store hands every call for that module to it. Answers keep the list contract
 *: list() returns ['data' => rows, 'meta' => [current_page, last_page, per_page, total]].
 *
 * In sync mode the server's copy comes through put() (the pull, "use theirs", a discarded change going back) and
 * forget() empties it at sign-out; a backup reads it through list() and restores it through put().
 */
interface LocalModuleStore
{
    public function list(array $filters, array $params): array;

    public function view(string $id): ?array;

    /** Creates (no $id) or edits; returns the stored record. */
    public function save(array $record, ?string $id): array;

    public function delete(string $id): void;

    /** Keeps a record as it is given (the server's copy, a backup's), under its own id and version: created or replaced. */
    public function put(string $id, array $record): void;

    /** Every record this module keeps on the phone goes (signing out, a restore). */
    public function forget(): void;
}
