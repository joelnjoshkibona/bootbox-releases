<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaDownloadService
{
    /**
     * Download a media file by UUID.
     * Supports Range requests for resumable downloads and ETag caching.
     *
     * @param  array  $params  Contains 'uuid' of media to download
     * @param  Request|null  $request  Optional request for Range/ETag headers
     */
    public function execute(array $params, ?Request $request = null): BinaryFileResponse|StreamedResponse|JsonResponse
    {
        try {
            $validParams = $this->validateParams($params);
            $model = MediaModel::where('uuid', $validParams['uuid'])->firstOrFail();

            return $this->process($validParams, $model, $request);
        } catch (ApplicationException $e) {
            return response()->json(Helpers::error($e->getMessage(), 422, $e->getData()), 422);
        } catch (ModelNotFoundException $e) {
            return response()->json(Helpers::error(__('messages.file_not_found'), 404), 404);
        }
    }

    /**
     * Validate download parameters.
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
     * Process file download with Range/ETag support.
     */
    public function process(array $validParams, MediaModel $model, ?Request $request = null): BinaryFileResponse|StreamedResponse|JsonResponse
    {
        // a file kept elsewhere (a product's disk: S3…) is streamed from there, whole
        if (! $model->isLocal()) {
            if (! $model->fileExists()) {
                return response()->json(Helpers::error(__('messages.file_deleted'), 404), 404);
            }

            return $model->storage()->download($model->file_path, $model->original_name, [
                'Content-Type' => $model->mime_type ?? 'application/octet-stream',
                'Cache-Control' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'",
            ]);
        }

        $filePath = $model->getFullPath();

        if (! file_exists($filePath) || ! is_file($filePath) || ! is_readable($filePath)) {
            return response()->json(
                Helpers::error(__('messages.file_deleted'), 404),
                404
            );
        }

        $fileSize = filesize($filePath);
        $etag = $model->sha256 ?? md5_file($filePath);
        $contentType = $model->mime_type ?? 'application/octet-stream';
        $filename = $model->original_name;

        // ETag caching — return 304 if client has current version
        if ($request) {
            $ifNoneMatch = $request->header('If-None-Match');
            if ($ifNoneMatch && $ifNoneMatch === "\"$etag\"") {
                return response()->json(null, 304);
            }

            // Handle Range requests for resumable downloads
            $rangeHeader = $request->header('Range');
            if ($rangeHeader) {
                return $this->handleRangeRequest($filePath, $fileSize, $etag, $contentType, $filename, $rangeHeader);
            }
        }

        // Full file download
        return response()->download($filePath, $filename, [
            'Content-Type' => $contentType,
            'Content-Length' => $fileSize,
            'Accept-Ranges' => 'bytes',
            'ETag' => "\"$etag\"",
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /**
     * Handle HTTP Range requests for partial/resumable downloads.
     */
    protected function handleRangeRequest(
        string $filePath,
        int $fileSize,
        string $etag,
        string $contentType,
        string $filename,
        string $rangeHeader
    ): StreamedResponse|JsonResponse {
        if (! preg_match('/bytes=(\d+)-(\d*)/', $rangeHeader, $matches)) {
            return response()->json(
                Helpers::error(__('messages.range_invalid'), 416),
                416
            );
        }

        $start = (int) $matches[1];
        $end = ! empty($matches[2]) ? (int) $matches[2] : $fileSize - 1;

        if ($start >= $fileSize || $end >= $fileSize || $start > $end) {
            return response()->json(
                Helpers::error(__('messages.range_not_satisfiable'), 416),
                416
            );
        }

        $length = $end - $start + 1;

        return response()->streamDownload(function () use ($filePath, $start, $length) {
            $stream = fopen($filePath, 'rb');
            fseek($stream, $start);

            $remaining = $length;
            $bufferSize = 8192;

            while ($remaining > 0 && ! feof($stream)) {
                $readSize = min($bufferSize, $remaining);
                $data = fread($stream, $readSize);
                if ($data === false) {
                    break;
                }
                echo $data;
                $remaining -= strlen($data);
                flush();
            }

            fclose($stream);
        }, $filename, [
            'Content-Type' => $contentType,
            'Content-Length' => $length,
            'Content-Range' => "bytes $start-$end/$fileSize",
            'Accept-Ranges' => 'bytes',
            'ETag' => "\"$etag\"",
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ])->setStatusCode(206);
    }
}
