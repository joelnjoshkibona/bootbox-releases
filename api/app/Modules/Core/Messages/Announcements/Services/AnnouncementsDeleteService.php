<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

class AnnouncementsDeleteService
{
    public function execute(array $data, array $params): array
    {
        if (($held = ActionGate::holdsDelete($this, $params)) !== null) {
            return $held; // it waits for approval
        }
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = AnnouncementsModel::where('uuid', $validParams['uuid'])->first();
            if (! $model) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Record']), 404);
            }
            $result = $this->process($data, $validParams, $model);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator($params, [
            'uuid' => ['required', 'string', 'exists:announcements,uuid'],
        ])->validate();
    }

    public function process(array $data, array $validParams, AnnouncementsModel $model): array
    {
        if (! $model->isDraft()) {
            throw new ApplicationException(__('Only draft announcements can be deleted.'));
        }
        $model->delete();

        return Helpers::success([], __('messages.deleted', ['resource' => 'Announcement']));
    }
}
