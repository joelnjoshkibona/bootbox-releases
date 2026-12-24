<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\PagedListCsv;

/** GET /roles/{uuid}/holders/export: a role's Users tab as a file, the role's name in the file name. */
class RoleHoldersCsv extends PagedListCsv
{
    protected array $pathScope = ['role'];

    protected function page(ExportView $view, array $query): array
    {
        return app(RolesHoldersService::class)->execute(['uuid' => $view->uuid] + $query);
    }

    public function columns(ExportView $view, ExportText $t): array
    {
        $names = fn (array $list) => implode('; ', array_map(fn ($x) => ExportText::str(is_array($x) ? ($x['name'] ?? null) : $x), $list));

        return [
            [$t->t('roles.users.colUser'), fn (array $h) => $h['name']],
            [$t->t('roles.users.email'), fn (array $h) => $h['email']],
            [$t->t('roles.users.phone'), fn (array $h) => $h['phone']],
            [$t->t('roles.users.colLocations'), fn (array $h) => $names($h['locations'] ?? [])],
            [$t->t('roles.users.colDirect'), fn (array $h) => $names($h['direct'] ?? [])],
        ];
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName('users', RolesModel::query()->where('uuid', (string) $view->uuid)->firstOrFail()->name);
    }
}
