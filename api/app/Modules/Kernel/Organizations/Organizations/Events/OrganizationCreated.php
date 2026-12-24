<?php

namespace App\Modules\Kernel\Organizations\Organizations\Events;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new organization exists (POST /organizations/create). Dispatched inside the organization, in the creating
 * transaction, after the creator's Owner row and the default settings: a module that gives every organization
 * something to start with (workflows, categories, a default record) listens from its own Providers/.
 */
class OrganizationCreated
{
    use Dispatchable;

    public function __construct(public readonly LocationsModel $organization) {}
}
