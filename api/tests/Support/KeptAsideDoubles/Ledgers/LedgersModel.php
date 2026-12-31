<?php

namespace Tests\Support\KeptAsideDoubles\Ledgers;

use App\Platform\Models\BaseModel;

/** A record whose table carries no deleted mark (another system reads it): its deletes are kept aside. */
class LedgersModel extends BaseModel
{
    protected $table = 'ledgers';

    public $timestamps = false;
}
