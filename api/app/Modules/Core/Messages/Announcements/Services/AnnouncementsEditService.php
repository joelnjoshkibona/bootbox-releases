<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnnouncementsEditService
{
    public function execute(array $data, array $params, ?UploadedFile $csvFile = null): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = AnnouncementsModel::where('uuid', $validParams['uuid'])->first();
            if (! $model) {
                throw new \Exception(__('messages.not_found', ['resource' => 'Record']), 404);
            }
            $validData = $this->validateData($data, $model);
            if (($held = ActionGate::holdsSave($this, $validData + ($csvFile ? ['csv_file' => $csvFile] : []), $validParams, $model, check: fn () => $this->refuseSent($model))) !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }
            $result = $this->process($validData, $validParams, $model, $csvFile);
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

    protected function validateData(array $data, AnnouncementsModel $model): array
    {
        return validator($data, [
            'title' => 'sometimes|required|string|max:255',
            'template_data' => 'nullable|array',
            'subject' => 'sometimes|required|string|max:500',
            'body_html' => 'sometimes|required|string',
            'body_text' => 'sometimes|required|string',
            'recipients' => 'sometimes|array|min:1',
            'recipients.*.type' => 'required_with:recipients|string|in:user,role',
            'recipients.*.id' => 'required_with:recipients|integer',
            'channels' => 'nullable|array',
            'channels.*' => 'string|in:email,sms,inapp,push',
        ])->validate();
    }

    public function process(array $validData, array $validParams, AnnouncementsModel $model, ?UploadedFile $csvFile = null): array
    {
        $this->refuseSent($model);

        if ($csvFile) {
            $validData['csv_media_id'] = app(MediaService::class)->createFile($csvFile, Auth::id());
        }

        $validData = $this->beforeUpdate($validData, $model);
        $model->update($validData);

        return Helpers::success($this->afterUpdate($validData, $model->fresh()), __('messages.updated', ['resource' => 'Announcement']));
    }

    private function refuseSent(AnnouncementsModel $model): void
    {
        if (! $model->isDraft()) {
            throw new ApplicationException(__('Only draft announcements can be edited.'));
        }
    }

    public function beforeUpdate(array $data, AnnouncementsModel $model): array
    {
        $data['updated_by_id'] = Auth::id();

        return $data;
    }

    public function afterUpdate(array $data, AnnouncementsModel $model): AnnouncementsModel
    {
        return $model;
    }
}
