<?php

namespace App\Modules\Core\Approvals\Requests;

use App\Platform\Http\ModuleSelect;
use Illuminate\Database\Eloquent\Builder;

/** A request has no `name`: its number identifies it, and the reason carries the subject. module.json "select". */
class RequestsSelect implements ModuleSelect
{
    public function query(string $search): Builder
    {
        $query = RequestsModel::query()->select(['requests.*', 'requests.number as name']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('requests.number', 'like', "%{$search}%")
                    ->orWhere('requests.reason', 'like', "%{$search}%");
            });
        }

        return $query;
    }
}
