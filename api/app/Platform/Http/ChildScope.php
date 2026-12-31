<?php

namespace App\Platform\Http;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Child tabs for a module's controller: on a child tab's route its rows are the parent's only. On the module's own routes
 * these return null and the data unchanged, so one controller serves both.
 */
trait ChildScope
{
    /**
     * The query for this module's rows under the parent, the link column and the parent's id; null on a flat route. The
     * parent is found through its own record scope: one out of reach, or in another organization, is a 404.
     *
     * @param  class-string  $model
     * @return array{query: Builder, via: string, id: int}|null
     */
    protected function childScope(Request $request, string $model): ?array
    {
        $p86 = $request->attributes->get('p86');
        if (! is_array($p86)) {
            return null;
        }
        $parentModel = ModuleRegistry::enabled()[$p86['parent']]['namespace']."\\{$p86['parent']}Model";
        $parent = $parentModel::applyRecordScope($parentModel::query())->where('uuid', $p86['uuid'])->firstOrFail();

        return ['query' => $model::applyRecordScope($model::query())->where($p86['via'], $parent->id), 'via' => $p86['via'], 'id' => (int) $parent->id];
    }

    /** On a child tab's route the link to the parent is the parent's: set here, and another value sent is refused. */
    protected function lockToParent(array $data, ?array $scope): array
    {
        if ($scope === null) {
            return $data;
        }
        if (array_key_exists($scope['via'], $data) && $data[$scope['via']] !== null && (int) $data[$scope['via']] !== $scope['id']) {
            throw ValidationException::withMessages([$scope['via'] => __('This belongs to the record it was opened from.')]);
        }

        return [$scope['via'] => $scope['id']] + $data;
    }
}
