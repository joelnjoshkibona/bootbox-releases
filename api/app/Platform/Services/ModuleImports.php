<?php

namespace App\Platform\Services;

/**
 * Imports a kept file into a module (bound by the module that reads import blocks). The run that keeps an import
 * calls it as the user who asked, inside their organization.
 */
interface ModuleImports
{
    /**
     * @return array{file: string, headers: list<string>, new: int, updated: int, skipped: int, wrong: int, nothing?: bool, rows: list<array{row: int, kind: string, why: string, cells: array<string, string>}>, rows_count: int, all_rows: list<array>, refused: ?string}
     */
    public function import(string $module, string $token, array $plan, ?int $organizationId): array;

    /** Keeps the file until forget(): a request holds it while it waits to be decided. */
    public function hold(string $token): void;

    /** Deletes the kept file (imported, failed or canceled). */
    public function forget(string $token): void;
}
