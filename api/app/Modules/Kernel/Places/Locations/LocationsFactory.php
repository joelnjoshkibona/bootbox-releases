<?php

namespace App\Modules\Kernel\Places\Locations;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LocationsModel>
 */
class LocationsFactory extends Factory
{
    protected $model = LocationsModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Name '.uniqid(),
            'code' => 'Test Code '.uniqid(),
            'location_type_id' => LocationTypesModel::factory(),
            // a location inside the current (else the first) organization; root() makes a new organization.
            'parent_id' => fn () => CurrentOrganization::instance()->id()
                ?? Organizations::query()->orderBy('id')->value('id'),
            'status_id' => StatusesModel::factory(),
            'created_by_id' => 1,
        ];
    }

    /** A root location: a new organization, active (the public respondent API refuses organizations that are not). */
    public function root(): static
    {
        return $this->state(fn () => ['parent_id' => null, 'location_type_id' => 1, 'status_id' => StatusesModel::ACTIVE]);
    }
}
