<?php

namespace App\Modules\Kernel\System\ActionRuns;

use App\Platform\Models\UnloggedModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** one run of a declared action on a record (its effects follow). Never journaled itself. */
class ActionRunsModel extends UnloggedModel
{
    protected $table = 'action_runs';

    protected $casts = ['subject_id' => 'integer', 'approval_request_id' => 'integer', 'reversed_by_run_id' => 'integer'];

    public function effects(): HasMany
    {
        return $this->hasMany(ActionRunEffectsModel::class, 'run_id')->orderBy('seq');
    }
}
