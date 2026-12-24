<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use Illuminate\Support\Str;

/**
 * "New location under Arusha": the Locations form opened with its parent locked (module.json form_context). The check
 * before opening names the parent or refuses one the user can't see; a save sent with the context keeps the fixed
 * fields fixed, whatever the link or the body was changed to.
 */
class LocationsFormContextTest extends LocationsTestCase
{
    private function body(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Arusha Depot '.uniqid(),
            'code' => 'ARU-'.Str::upper(Str::random(5)),
            'location_type_id' => LocationTypesModel::factory()->create()->id,
            'status_id' => StatusesModel::ACTIVE,
        ], $overrides);
    }

    public function test_the_check_names_a_locked_parent_the_user_can_see(): void
    {
        $arusha = $this->createLocationFixture(['name' => 'Arusha Branch']);

        $this->getJson("/api/locations/create/check?lock[parent_id]={$arusha->uuid}")
            ->assertOk()
            ->assertJsonPath('data.locked.parent_id.value', $arusha->id)
            ->assertJsonPath('data.locked.parent_id.label', 'Arusha Branch');
    }

    public function test_the_check_refuses_a_parent_the_user_cannot_see_and_a_field_the_form_cannot_fix(): void
    {
        $this->getJson('/api/locations/create/check?lock[parent_id]='.Str::uuid())
            ->assertStatus(403)
            ->assertJsonPath('message', "This form can't be opened for that Parent: it isn't one you can see.");

        $this->getJson('/api/locations/create/check?lock[name]=Arusha')
            ->assertStatus(403)
            ->assertJsonPath('data.field', 'name');
    }

    public function test_a_save_keeps_a_locked_parent_and_fills_it_when_left_out(): void
    {
        $arusha = $this->createLocationFixture();
        $other = $this->createLocationFixture();
        $context = ['lock' => ['parent_id' => $arusha->uuid]];

        $this->postJson('/api/locations/create', $this->body(['parent_id' => $other->id, 'context' => $context]))
            ->assertStatus(422)
            ->assertJsonPath('errors.parent_id.0', "Parent is fixed for this form and can't be changed.");

        $made = $this->postJson('/api/locations/create', $this->body(['context' => $context]))->assertStatus(201);
        $this->assertSame($arusha->id, (int) $made->json('data.parent_id'));
    }

    public function test_a_hidden_value_is_fixed_too_and_a_save_without_context_is_untouched(): void
    {
        $arusha = $this->createLocationFixture();

        $this->postJson('/api/locations/create', $this->body(['parent_id' => $arusha->id, 'code' => 'ARU-99', 'context' => ['hide' => ['code' => 'ARU-02']]]))
            ->assertStatus(422)
            ->assertJsonPath('errors.code.0', "Code is fixed for this form and can't be changed.");

        $this->postJson('/api/locations/create', $this->body(['parent_id' => $arusha->id]))->assertStatus(201);
    }
}
