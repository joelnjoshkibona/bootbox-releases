<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class AnnouncementsViewService
{
    // 'template' was removed here — AnnouncementsModel has no template()
    // relationship (the DB-driven Templates system was removed project-wide
    // in favor of plain Mailables; see AnnouncementsModel's fillable/casts,
    // which have no template reference either). Leaving it in caused every
    // /announcements/{uuid}/view request to throw
    // Illuminate\Database\Eloquent\RelationNotFoundException at $model->load().
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    public function execute(array $params): array
    {
        try {
            $validParams = $this->validateParams($params);
            $model = AnnouncementsModel::withTrashed()->where('uuid', $validParams['uuid'])->first();
            if (! $model) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Record']), 404);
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
        return validator($params, [
            'uuid' => ['required', 'string'],
        ])->validate();
    }

    public function process(array $validParams, AnnouncementsModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);

        return Helpers::success($model->toArray(), __('messages.retrieved', ['resource' => 'Record']));
    }
}
