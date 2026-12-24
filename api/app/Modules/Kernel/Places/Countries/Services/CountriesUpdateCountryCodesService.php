<?php

namespace App\Modules\Kernel\Places\Countries\Services;

use App\Modules\Kernel\Places\Countries\CountriesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;

class CountriesUpdateCountryCodesService
{
    public function execute(array $data, string $uuid, array $params = []): array
    {
        try {
            return $this->process($data, $uuid, $params);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (UniqueConstraintViolationException $e) {
            return Helpers::error('This record conflicts with an existing one (duplicate value for a unique field or field combination).', 422);
        } catch (\Exception $e) {
            throw $e;
        }
    }

    protected function process(array $data, string $uuid, array $params = []): array
    {
        $country = CountriesModel::where('uuid', $uuid)->firstOrFail();

        $validated = validator($data, [
            'nicename' => 'required|string|max:255',
            'iso3' => 'required|string|max:3',
            'numcode' => 'nullable|integer',
            'phonecode' => 'nullable|integer',
        ])->validate();

        $country->update($validated);

        return Helpers::success($country->fresh(), 'Country codes updated successfully');
    }
}
