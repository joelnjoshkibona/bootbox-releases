<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A model that skips the activity log (BaseModel's HasHistory). For respondent-side tables that are written on
 * every heartbeat, autosave or answer, or that carry secrets (token and code hashes): copying their rows into
 * activity_logs would flood it and spread those hashes. Mass assignment is open, like BaseModel.
 */
abstract class UnloggedModel extends Model
{
    protected $guarded = [];
}
