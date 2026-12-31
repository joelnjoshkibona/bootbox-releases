<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleaseChangelogEntries\PhoneReleaseChangelogEntriesModel;
use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PhoneReleasesDeleteService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? PhoneReleasesModel::query())->where('uuid', $validParams['uuid'])->firstOrFail();
            $result = $this->process($data, $validParams, $model);
            DB::commit();

            return $result;
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return Helpers::error(__('messages.not_found', ['resource' => 'Release']), 404);
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        $validator = Validator::make($params, [
            'uuid' => 'required|string|exists:phone_releases,uuid',
        ]);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    public function process(array $data, array $validParams, PhoneReleasesModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);

        // Changelog entries have no independent lifecycle -- cascade a real
        // (force) delete, matching the parent's own hard-delete below.
        PhoneReleaseChangelogEntriesModel::where('phone_release_id', $model->id)->forceDelete();

        // Hard delete: even though the model has SoftDeletes, a "deleted"
        // release must not keep serving downloads via the public
        // download/update-check endpoints, so we bypass the trash bin here.
        $model->forceDelete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, __('messages.deleted', ['resource' => 'Release']));
    }

    public function beforeDelete($data, array $validParams, PhoneReleasesModel $model)
    {
        // Delete the APK media file. Media-deletion failure must never
        // block the release record itself from being deleted.
        if ($model->apk_media_id) {
            try {
                app(MediaService::class)->deleteFile($model->apk_media_id, [['phone_releases', $model->id]]);
            } catch (\Exception $e) {
                // Swallow: media cleanup is best-effort and must not
                // prevent the release record from being deleted.
            }
        }

        // Delete the OTA media file. Same rationale as above.
        if ($model->ota_media_id) {
            try {
                app(MediaService::class)->deleteFile($model->ota_media_id, [['phone_releases', $model->id]]);
            } catch (\Exception $e) {
                // Swallow: media cleanup is best-effort and must not
                // prevent the release record from being deleted.
            }
        }

        return $data;
    }

    public function afterDelete($data, array $validParams, PhoneReleasesModel $model)
    {
        // After Delete

        return $data;
    }
}
