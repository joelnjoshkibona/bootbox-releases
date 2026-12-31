<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use Illuminate\Validation\ValidationException;

/** A product adds its own rules to the platform's records with model events: they are called, and a refusal reaches the user. */
class ProductRulesAreHeardTest extends UserLocationsTestCase
{
    public function test_a_products_listener_hears_a_user_given_a_location_and_a_role_changed_there(): void
    {
        $heard = 0;
        UserLocationsModel::saved(function () use (&$heard): void {
            $heard++;
        });

        $access = $this->createUserLocationFixture();
        $this->assertSame(1, $heard);

        $access->update(['role_id' => RolesModel::factory()->create()->id]);
        $this->assertSame(2, $heard);
    }

    public function test_a_products_refusal_of_a_users_permissions_says_why_and_saves_nothing(): void
    {
        $access = $this->createUserLocationFixture(['granted_permissions' => []]);
        UserLocationsModel::saved(function (): void {
            throw ValidationException::withMessages(['granted_permissions' => 'Not in your package.']);
        });

        $this->postJson("/api/user-locations/{$access->uuid}/manage-permissions", ['granted_permissions' => ['Countries.list']])
            ->assertStatus(422)
            ->assertJsonPath('errors.granted_permissions.0', 'Not in your package.');
        $this->assertSame([], $access->fresh()->granted_permissions);
    }
}
