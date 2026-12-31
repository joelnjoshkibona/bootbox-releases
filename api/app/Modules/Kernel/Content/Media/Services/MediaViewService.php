<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaViewService
{
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    /**
     * View a media file by UUID (inline display).
     * Streams the file for inline viewing in browser.
     *
     * @param  array  $params  Contains 'uuid' of media to view
     * @return StreamedResponse The file response for inline viewing
     *
     * @throws ApplicationException For validation failures (422)
     * @throws ModelNotFoundException If media not found (404)
     * @throws \Exception For file system errors (500)
     */
    public function execute(array $params): BinaryFileResponse|StreamedResponse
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
     * Validate view parameters.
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
                'uuid' => ['required', 'string'],
            ], [
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.required' => 'The Uuid is required.',
            ]
        )->validate();
    }

    /**
     * Process file view request.
     * Returns file for inline display (not as attachment).
     *
     * @param  array  $validParams  Validated parameters
     * @param  MediaModel  $model  The media model
     * @return StreamedResponse The file response for inline viewing
     *
     * @throws ApplicationException If file not accessible
     */
    public function process(array $validParams, MediaModel $model): BinaryFileResponse|StreamedResponse
    {
        $headers = [
            'Content-Type' => $model->mime_type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ];

        // a file kept elsewhere (a product's disk: S3…) is streamed from there
        if (! $model->isLocal()) {
            if (! $model->fileExists()) {
                throw new ApplicationException(__('messages.file_deleted'), ['file' => __('File not found on disk')]);
            }

            return $model->storage()->response($model->file_path, $model->original_name, $headers, 'inline');
        }

        $filePath = $model->getFullPath();

        if (! file_exists($filePath) || ! is_file($filePath) || ! is_readable($filePath)) {
            throw new ApplicationException(
                __('messages.file_deleted'),
                ['file' => __('File not found on disk')]
            );
        }

        return response()->file($filePath, [
            'Content-Type' => $model->mime_type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }
}
