<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Platform\Actions\ReverseAction;

/** Reopen (module.json "actions.reopen") undoes the task's last Close: all it did, and its status. Written once by the generator: this file is yours. */
class TasksReopenService extends ReverseAction {}
