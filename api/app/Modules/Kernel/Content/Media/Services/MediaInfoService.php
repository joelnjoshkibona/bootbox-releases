<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class MediaInfoService
{
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    /**
     * Get file information by UUID.
     *
     * @param  array  $params  Contains 'uuid' of media
     * @return array Response array with file metadata
     *
     * @throws ApplicationException For validation failures (422)
     * @throws ModelNotFoundException If media not found (404)
     * @throws \Exception For database errors (500)
     */
    public function execute(array $params): array
    {
        try {
            // CRITICAL: Validate parameters first
            $validParams = $this->validateParams($params);

            // Fetch model using proper pattern - firstOrFail() throws ModelNotFoundException
            $model = MediaModel::where('uuid', $validParams['uuid'])->firstOrFail();

            return $this->process($validParams, $model);
        } catch (ApplicationException $e) {
            throw $e;  // Let controller handle 422 error
        } catch (ModelNotFoundException $e) {
            throw $e;  // Let controller handle 404 error
        }
    }

    /**
     * Validate info parameters.
     *
     * @param  array  $params  Request parameters including uuid
     * @return array Validated parameters
     *
     * @throws ApplicationException If validation fails
     */
    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:media,uuid'],
            ], [
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.required' => 'The Uuid is required.',
                'uuid.exists' => 'The selected Uuid does not exist in Media.',
            ]
        )->validate();
    }

    /**
     * Format file metadata for response.
     *
     * @param  MediaModel  $model  The media model
     * @return array Formatted metadata
     */
    public function formatMediaInfo(MediaModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);

        // Return file information
        return [
            'id' => $model->id,
            'media_id' => $model->id, // Alias for media_id as requested
            'uuid' => $model->uuid,
            'original_name' => $model->original_name,
            'extension' => $model->extension,
            'mime_type' => $model->mime_type,
            'size' => $model->size,
            'size_human' => $this->formatBytes($model->size),
            'file_path' => $model->file_path,
            'disk' => $model->disk,
            'file_exists' => $model->fileExists(),
            'created_at' => $model->created_at,
            'updated_at' => $model->updated_at,
            'creator' => $model->creator,
            'updater' => $model->updater,
        ];
    }

    /**
     * Process file info request.
     *
     * @param  array  $validParams  Validated parameters
     * @param  MediaModel  $model  The media model
     * @return array Response with file metadata
     */
    public function process(array $validParams, MediaModel $model): array
    {
        $data = $this->formatMediaInfo($model);

        return Helpers::success($data, 'Media information fetched successfully');
    }

    /**
     * Format bytes to human readable format
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision).' '.$units[$i];
    }
}
