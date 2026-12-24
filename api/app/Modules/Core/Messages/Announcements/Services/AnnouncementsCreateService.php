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

class AnnouncementsCreateService
{
    public function execute(array $data, ?UploadedFile $csvFile = null, array $params = []): array
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            if (($held = ActionGate::holdsSave($this, $validData + ($csvFile ? ['csv_file' => $csvFile] : []))) !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }
            $result = $this->process($validData, $csvFile);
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

    protected function validateData(array $data): array
    {
        return validator($data, [
            'title' => 'required|string|max:255',
            'template_data' => 'nullable|array',
            'subject' => 'required|string|max:500',
            'body_html' => 'required|string',
            'body_text' => 'required|string',
            'recipients' => 'required_without:csv_file|array|min:1',
            'recipients.*.type' => 'required_with:recipients|string|in:user,role',
            'recipients.*.id' => 'required_with:recipients|integer',
            'channels' => 'nullable|array',
            'channels.*' => 'string|in:email,sms,inapp,push',
            'csv_file' => 'nullable',
        ])->validate();
    }

    public function process(array $validData, ?UploadedFile $csvFile = null): array
    {
        $validData = $this->beforeCreate($validData);

        // The upload itself is not a column: it is stored as media and the announcement keeps its id.
        unset($validData['csv_file']);
        if ($csvFile) {
            $validData['csv_media_id'] = app(MediaService::class)->createFile($csvFile, Auth::id());
        }

        // Ensure recipients is always an array (may be absent in CSV mode)
        $validData['recipients'] = $validData['recipients'] ?? [];

        $model = AnnouncementsModel::create($validData);
        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, __('messages.created', ['resource' => 'Announcement']), 201);
    }

    public function beforeCreate(array $data): array
    {
        $data['created_by_id'] = Auth::id();
        $data['status'] = 'draft';

        return $data;
    }

    public function afterCreate(array $validData, AnnouncementsModel $model): AnnouncementsModel
    {
        return $model;
    }
}
