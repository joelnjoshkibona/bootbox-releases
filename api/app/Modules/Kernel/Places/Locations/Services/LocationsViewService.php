<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Countries\CountriesModel;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class LocationsViewService
{
    protected static array $eagerLoadRelationships = ['locationType', 'parent', 'status', 'creator', 'updater'];

    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null)
    {
        try {
            $validParams = $this->validateParams($params);
            $model = $query !== null
                ? $query->where(['uuid' => $validParams['uuid']])->first()
                : LocationsModel::withTrashed()->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }

            return $this->process($validParams, $model);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string'],
            ], [
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.required' => 'The Uuid is required.',
            ]
        )->validate();
    }

    public function afterFetch(array $validParams, LocationsModel $model): array
    {
        LocationsAccess::assertReach((int) $model->id);

        $model->load(['locationType', 'parent.locationType', 'status', 'creator', 'updater', 'children' => fn ($q) => $q->with('locationType', 'status')->orderBy('name')]);
        $reach = array_flip(LocationsAccess::visibleIds());
        $ref = fn (?LocationsModel $l) => $l ? ['id' => $l->id, 'uuid' => $l->uuid, 'label' => $l->name, 'sub' => trim(($l->locationType?->name ? str($l->locationType->name)->lower()->ucfirst()->value() : '').' · '.$l->code, ' ·')] : null;

        $ancestors = LocationsModel::query()
            ->whereIn('id', LocationClosuresModel::query()->where('descendant_id', $model->id)->where('ancestor_id', '!=', $model->id)->pluck('ancestor_id'))
            ->with('locationType')
            ->get()
            ->sortBy(fn ($l) => LocationClosuresModel::query()->where('ancestor_id', $l->id)->where('descendant_id', $model->id)->value('depth'), SORT_REGULAR, true)
            ->values()
            ->map(fn ($l) => $ref($l) + ['reachable' => isset($reach[$l->id])])
            ->all();

        $subtree = array_values(array_diff($model->getDescendantIds(), [$model->id]));
        $childIds = $model->children->pluck('id')->all();
        $usersAt = app(LocationsTreeService::class)->usersByLocation(array_merge([$model->id], $subtree));
        $uniqueUsers = fn (array $ids) => collect($ids)->flatMap(fn ($id) => array_column($usersAt[$id] ?? [], 'uuid'))->unique()->count();

        $data = $model->makeHidden(['parent', 'children', 'locationType', 'status', 'creator', 'updater'])->toArray();

        return $data + DeclaredFields::view('Locations', $model) + [
            'is_root' => $model->parent_id === null,
            'location_type' => $model->locationType ? ['id' => $model->locationType->id, 'label' => str($model->locationType->name)->lower()->ucfirst()->value(), 'sub' => $model->locationType->code, 'code' => $model->locationType->code] : null,
            'parent' => $ref($model->parent),
            'status' => $model->status ? ['id' => $model->status->id, 'label' => $model->status->name, 'sub' => null, 'key' => (string) $model->status->id === StatusesModel::INACTIVE ? 'inactive' : 'active'] : null,
            'country' => ($c = $model->country_id ? CountriesModel::query()->find($model->country_id) : null) ? ['id' => $c->id, 'label' => $c->name, 'sub' => $c->iso] : null,
            'photo' => $model->photo_media_id ? MediaModel::query()->whereKey($model->photo_media_id)->value('uuid') : null,
            'ancestors' => $ancestors,
            'subtree_ids' => array_merge([$model->id], $subtree),
            'children' => $model->children->filter(fn ($c) => isset($reach[$c->id]))->map(fn ($c) => [
                'id' => $c->id, 'uuid' => $c->uuid, 'name' => $c->name, 'code' => $c->code,
                'type_code' => $c->locationType?->code, 'status' => (string) $c->status_id === StatusesModel::INACTIVE ? 'inactive' : 'active',
                'users_count' => $uniqueUsers($c->getDescendantIds()),
            ])->values()->all(),
            'counts' => [
                'users_here' => count($usersAt[$model->id] ?? []),
                'users_total' => $uniqueUsers(array_merge([$model->id], $subtree)),
                'descendants' => count($subtree),
                'children' => count($childIds),
            ],
            'team' => app(LocationsUsersService::class)->team($model, 5),
            'created_by' => $model->creator ? ['name' => $model->creator->name, 'email' => $model->creator->email] : null,
            'updated_by' => $model->updater ? ['name' => $model->updater->name, 'email' => $model->updater->email] : null,
        ];
    }

    public function process(array $validParams, LocationsModel $model): array
    {
        $data = $this->afterFetch($validParams, $model);

        return Helpers::success($data, 'Record fetched successfully');
    }
}
