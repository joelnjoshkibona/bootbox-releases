<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Export\ExportView;
use App\Platform\Support\Export\PagedListCsv;

/** GET /locations/{uuid}/users/export: a location's Users tab as a file, the location's name in the file name. */
class LocationUsersCsv extends PagedListCsv
{
    protected array $pathScope = ['location'];

    private ?LocationsModel $location = null;

    protected function page(ExportView $view, array $query): array
    {
        return app(LocationsUsersService::class)->list((string) $view->uuid, $query);
    }

    public function columns(ExportView $view, ExportText $t): array
    {
        $names = fn (array $list) => implode('; ', array_map(fn ($x) => ExportText::str(is_array($x) ? ($x['name'] ?? null) : $x), $list));
        $here = $this->location($view)->name;

        return [
            [$t->t('locations.users.cols.user'), fn (array $a) => self::get($a, 'user.name')],
            [$t->t('locations.users.csv.email'), fn (array $a) => self::get($a, 'user.email')],
            [$t->t('locations.users.cols.mainRole'), fn (array $a) => self::get($a, 'main_role.name')],
            [$t->t('locations.users.cols.rolesHere'), fn (array $a) => $names($a['roles_here'] ?? [])],
            [$t->t('locations.users.csv.assignedAt'), fn (array $a) => ! empty($a['source']) ? $names($a['sources'] ?? [$a['source']]) : $here],
            [$t->t('locations.users.csv.granted'), fn (array $a) => $names($a['granted'] ?? [])],
            [$t->t('locations.users.csv.denied'), fn (array $a) => $names($a['denied'] ?? [])],
            [$t->t('locations.users.cols.since'), fn (array $a) => $t->month($a['since'] ?? null)],
        ];
    }

    public function fileName(ExportView $view, ExportText $t): string
    {
        return $t->fileName('users', $this->location($view)->name);
    }

    /** The location in the path, within the viewer's reach (404 / 403 otherwise, before the file starts). */
    private function location(ExportView $view): LocationsModel
    {
        if (! $this->location) {
            $this->location = LocationsModel::query()->where('uuid', (string) $view->uuid)->firstOrFail();
            LocationsAccess::assertReach((int) $this->location->id);
        }

        return $this->location;
    }
}
