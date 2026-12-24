<?php

namespace App\Modules\Kernel\System\ActionRuns;

use App\Platform\Models\UnloggedModel;

/** a record an action run created, changed (its values from before), deleted or restored. */
class ActionRunEffectsModel extends UnloggedModel
{
    protected $table = 'action_run_effects';

    public $timestamps = false;

    protected $casts = ['before' => 'array', 'model_id' => 'integer', 'seq' => 'integer', 'after_version' => 'integer'];
}
