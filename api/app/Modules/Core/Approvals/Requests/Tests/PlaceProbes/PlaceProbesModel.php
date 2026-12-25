<?php

namespace App\Modules\Core\Approvals\Requests\Tests\PlaceProbes;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;

/** A module whose records are users' places in locations, keyed by a uuid as theirs are: for the approval tests only. */
class PlaceProbesModel extends UserLocationsModel {}
