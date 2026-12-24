<?php

namespace App\Modules\Core\Work\Imports\Services;

use App\Platform\Actions\ActionGate;
use App\Platform\Services\ModuleImports;
use App\Platform\Support\ApplicationException;

class ModuleImportsService implements ModuleImports
{
    public function import(string $module, string $token, array $plan, ?int $organizationId): array
    {
        $import = ModuleImport::of($module);
        if ($import === null) {
            throw new \RuntimeException('This list no longer imports.');
        }
        try {
            $file = ImportFile::open($token, $module, $organizationId);
        } catch (ApplicationException $e) {
            throw new \RuntimeException($e->getMessage());
        }
        $r = ActionGate::approved((array) ($plan['approved'] ?? []), fn () => app(ModuleImporter::class)->run($import, $file, $plan, false));
        if ($r['refused'] !== null) {
            throw new \RuntimeException($r['refused']);
        }

        return ['file' => $file->name, 'headers' => $file->headers] + $r;
    }

    public function hold(string $token): void
    {
        ImportFile::hold($token);
    }

    public function forget(string $token): void
    {
        ImportFile::forget($token);
    }
}
