<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsDeleteCheckService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsDeleteService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsListService;
use App\Modules\Kernel\Users\UserLocations\Services\UserLocationsViewService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;

class LocationsUserLocationsService
{
    public function list(string $uuid, array $params = []): array
    {
        $parent = LocationsModel::where('uuid', $uuid)->firstOrFail();
        $query = UserLocationsModel::query()->where('location_id', $parent->id);
        $export = filter_var($params['export'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $format = $params['format'] ?? 'csv';

        return app(UserLocationsListService::class)->execute($params, $export, $format, $query);
    }

    public function view(string $uuid, string $itemUuid): array
    {
        $parent = LocationsModel::where('uuid', $uuid)->firstOrFail();
        $query = UserLocationsModel::query()->where('location_id', $parent->id);

        return app(UserLocationsViewService::class)->execute(['uuid' => $itemUuid], $query);
    }

    public function delete(string $uuid, string $itemUuid): array
    {
        $parent = LocationsModel::where('uuid', $uuid)->firstOrFail();
        $query = UserLocationsModel::query()->where('location_id', $parent->id);

        return app(UserLocationsDeleteService::class)->execute([], ['uuid' => $itemUuid], $query);
    }

    public function deleteCheck(string $uuid, string $itemUuid): array
    {
        $parent = LocationsModel::where('uuid', $uuid)->firstOrFail();
        $query = UserLocationsModel::query()->where('location_id', $parent->id);

        return app(UserLocationsDeleteCheckService::class)->execute(['uuid' => $itemUuid], $query);
    }
}
