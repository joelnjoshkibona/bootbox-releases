<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * POST /roles/{uuid}/duplicate: a custom role "X (copy)" (then "X (copy 2)" …) with the same permissions.
 * Duplicating a main role is how a custom role is made from it.
 */
class RolesDuplicateService
{
    /** $asked: the route's values a request to copy it kept (ActionGate); the copy is made from the role as it is then. */
    public function execute(array $params, array $asked = []): array
    {
        $params += $asked;
        try {
            $source = RolesModel::where('uuid', $params['uuid'] ?? '')->firstOrFail();
        } catch (ModelNotFoundException) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Role']), 404);
        }

        $taken = RolesModel::withTrashed()->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $name = $source->name.' (copy)';
        for ($n = 2; isset($taken[mb_strtolower($name)]); $n++) {
            $name = $source->name." (copy {$n})";
        }

        $values = ['name' => $name, 'description' => $source->description, 'permissions' => array_values((array) $source->permissions)];
        $held = ActionGate::holdsSave($this, $values, ['uuid' => $source->uuid], as: ['Roles', 'create']); // a copy is a new role
        if ($held !== null) {
            return $held;
        }

        $copy = DB::transaction(fn () => RolesModel::create($values + [
            'role_type' => 'custom',
            'status_id' => StatusesModel::ACTIVE,
            'created_by_id' => auth()->id(),
        ]));

        return Helpers::success($copy->fresh()->toArray(), 'Record created successfully', 201);
    }
}
