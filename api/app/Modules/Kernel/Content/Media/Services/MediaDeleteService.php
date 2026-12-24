<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MediaDeleteService
{
    /** @var array<int, array{0: string, 1: int}> rows letting go of the file (see MediaDeleteCheckService::relationshipsOf) */
    protected array $releasing = [];

    /**
     * Name the caller's own rows that are dropping their reference to the file, so they do not block the delete:
     * app(MediaDeleteService::class)->releasing([['phone_releases', $release->id]])->execute(...). Code only; a request
     * cannot set it.
     *
     * @param  array<int, array{0: string, 1: int}>  $rows
     */
    public function releasing(array $rows): static
    {
        $this->releasing = $rows;

        return $this;
    }

    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        if (($held = ActionGate::holdsDelete($this, $params, $query)) !== null) {
            return $held; // it waits for approval
        }
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? MediaModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, 'Record not found');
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
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:media,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in media.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, MediaModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Media not found.');
        }

        // A file a module's record still points at (its "media_references") is never deleted, whichever path asks:
        // the endpoint's guard runs the check, but code calls this service directly.
        $refusal = app(MediaDeleteCheckService::class)->refusal($model, $this->releasing);
        if ($refusal !== null) {
            throw new ApplicationException($refusal['message'], $refusal['data']);
        }

        // Delete the file from its disk, wherever it is kept
        if ($model->fileExists()) {
            try {
                if (! $model->storage()->delete($model->file_path)) {
                    throw new \Exception('the disk did not delete it');
                }
            } catch (\Exception $e) {
                throw new ApplicationException(
                    'Failed to delete file from storage: '.$e->getMessage(),
                    ['file' => 'File deletion failed']
                );
            }
        }

        // Delete the database record
        try {
            $model->delete();
        } catch (ApplicationException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ApplicationException(
                'Failed to delete media record: '.$e->getMessage(),
                ['database' => 'Record deletion failed']
            );
        }

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'File deleted successfully');
    }

    public function beforeDelete($data, array $validParams, MediaModel $model)
    {
        // Before Delete

        return $data;
    }

    public function afterDelete($data, array $validParams, MediaModel $model)
    {
        // After Delete

        return $data;
    }
}
