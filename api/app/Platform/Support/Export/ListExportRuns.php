<?php

namespace App\Platform\Support\Export;

/**
 * Where a list export goes (POST /<module>/list/export). The bound implementation makes the file in the background as
 * the user who asked, with its own page and a notification when it is ready. Nothing bound (the module that keeps runs
 * is switched off): the file is sent at once, as GET sends it.
 */
interface ListExportRuns
{
    /**
     * Starts a run of the export and returns it as its page reads it.
     *
     * @param  class-string<ListCsv>  $csv
     * @param  ?string  $permission  the permission the list's route asks for: checked again when the run is made
     * @return array<string, mixed>
     */
    public function start(string $csv, ExportView $view, string $fileName, ?string $permission): array;
}
