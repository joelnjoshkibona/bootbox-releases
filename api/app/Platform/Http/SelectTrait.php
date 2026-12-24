<?php

namespace App\Platform\Http;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;

/**
 * A module's own records belong in its own folder: a module whose label is not one column declares a
 * ModuleSelect in its module.json ("select"; see ModuleSelect, and WardsSelect or RequestsSelect for the pattern) or
 * names the column with the model's SELECT_LABEL. The method below predates that and stays for a Kernel module.
 *
 * A module WITHOUT a literal `name` column, a SELECT_LABEL or a "select" makes SelectController fail loudly (500) for
 * its pickers, which would break every form that references it.
 */
trait SelectTrait
{
    public static function formatNotificationActions($search)
    {
        $query = NotificationActionsModel::query()->where('is_active', true);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('label', 'like', "%{$search}%")
                    ->orWhere('action_key', 'like', "%{$search}%");
            });
        }

        return $query;
    }
}
