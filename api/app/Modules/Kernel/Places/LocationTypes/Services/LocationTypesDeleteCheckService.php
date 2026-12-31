<?php

namespace App\Modules\Kernel\Places\LocationTypes\Services;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class LocationTypesDeleteCheckService
{
    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException(__('UUID is required'));
            }

            $record = ($query ?? LocationTypesModel::query())->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException(__('Record not found'));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships);

            return Helpers::success([
                'record' => $record->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(LocationTypesModel $record): array
    {
        $relationships = [];

        // Locations reference this type via location_type_id — matches the
        // guard enforced by app(LocationTypesDeleteService::class)->beforeDelete().
        $locationsCount = LocationsModel::where('location_type_id', $record->id)->count();
        if ($locationsCount > 0) {
            $relationships[] = [
                'name' => 'locations',
                'count' => $locationsCount,
                'label' => 'Locations Using This Type',
                'message' => __('messages.has_location_types', ['count' => $locationsCount]),
            ];
        }

        return $relationships;
    }
}
