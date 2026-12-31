<?php

namespace Tests\Support;

use Tests\Support\ProductRoleDoubles\ProductModules;

/**
 * For a test of the platform's own roles, which gives Editor or Viewer to a user: it runs with every main role offered,
 * though the product these tests came with may leave some out (role_choices in one of its modules).
 */
trait OffersThePlatformsRoles
{
    protected function setUpOffersThePlatformsRoles(): void
    {
        ProductModules::withoutRoleChoices();
        $this->beforeApplicationDestroyed(fn () => ProductModules::reset());
    }
}
