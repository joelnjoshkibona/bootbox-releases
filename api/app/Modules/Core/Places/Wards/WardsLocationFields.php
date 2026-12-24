<?php

namespace App\Modules\Core\Places\Wards;

use App\Platform\Forms\RecordFields;
use Illuminate\Database\Eloquent\Model;

/** A location's ward, on its form and its page: picking one fills in the region and the district. */
class WardsLocationFields implements RecordFields
{
    public function rules(): array
    {
        return ['ward_id' => ['nullable', 'integer', 'exists:wards,id']];
    }

    public function resolve(array $valid, ?Model $current): array
    {
        // The ward decides region and district: a new ward brings its own, the same ward keeps a district edited by hand.
        if (! empty($valid['ward_id']) && ($ward = WardsModel::query()->find($valid['ward_id']))) {
            $valid['region'] = $ward->region;
            if (! $current || (int) $current->ward_id !== (int) $ward->id || empty($valid['district'])) {
                $valid['district'] = $ward->district;
            }
        }

        return $valid;
    }

    public function view(Model $model): array
    {
        $ward = $model->ward_id ? WardsModel::query()->find($model->ward_id) : null;

        return ['ward' => $ward ? ['id' => $ward->id, 'label' => $ward->name, 'sub' => trim($ward->district.', '.$ward->region, ', ')] : null];
    }
}
