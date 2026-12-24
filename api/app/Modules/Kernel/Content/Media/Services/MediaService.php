<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MediaService - Static service class for other modules to interact with Media
 *
 * This service provides easy-to-use methods for other modules to:
 * - Upload files
 * - Delete files
 * - Get file information
 * - Get file responses for viewing/downloading
 */
class MediaService
{
    /**
     * Upload a file and return the media_id
     *
     * @param  UploadedFile  $file  The uploaded file
     * @param  int|null  $createdById  Optional user ID who created the file
     * @return int The media_id (id) of the created media record
     *
     * @throws \Exception
     */
    public function createFile(UploadedFile $file, ?int $createdById = null): int
    {
        $result = app(MediaCreateService::class)->execute([
            'file' => $file,
            'created_by_id' => $createdById,
        ]);

        if (! $result['status']) {
            throw new \Exception($result['message'], $result['code']);
        }

        return $result['data']->id; // Return media_id
    }

    /**
     * Delete a file by media_id
     *
     * @param  int  $mediaId  The media_id to delete
     * @param  array<int, array{0: string, 1: int}>  $releasing  the caller's own rows dropping their reference, as
     *                                                           [table, id] pairs; any other record still using the file refuses the delete
     * @return bool True if successful
     *
     * @throws \Exception
     */
    public function deleteFile(int $mediaId, array $releasing = []): bool
    {
        $media = MediaModel::find($mediaId);

        if (! $media) {
            throw new \Exception(__('messages.not_found', ['resource' => 'Media']), 404);
        }

        // app(MediaDeleteService::class)->execute() takes (array $data, array $params, ...)
        // — the uuid is a route/identifying PARAM, not a data field (mirrors
        // every other Edit/Delete service's `$data` vs `$params` split; see
        // app(MediaDeleteService::class)->validateParams(), which reads it from $params).
        // Passing it as the lone $data arg used to throw an ArgumentCountError
        // (missing required $params) — an \Error, not an \Exception, so it
        // silently escaped every caller's `catch (\Exception $e)` and surfaced
        // as an uncaught 500. Confirmed live via PhoneReleasesEditService's
        // re-upload cleanup and PhoneReleasesDeleteService's hard-delete
        // cleanup, both of which call this method.
        $result = ActionGate::within(fn () => app(MediaDeleteService::class)->releasing($releasing)->execute([], ['uuid' => $media->uuid])); // part of the caller's own change

        if (! $result['status']) {
            throw new \Exception($result['message'], $result['code']);
        }

        return true;
    }

    /**
     * Delete a file by UUID
     *
     * @param  string  $uuid  The UUID of the media to delete
     * @param  array<int, array{0: string, 1: int}>  $releasing  see deleteFile()
     * @return bool True if successful
     *
     * @throws \Exception
     */
    public function deleteFileByUuid(string $uuid, array $releasing = []): bool
    {
        // See deleteFile() above for why $uuid must be passed as $params, not $data.
        $result = ActionGate::within(fn () => app(MediaDeleteService::class)->releasing($releasing)->execute([], ['uuid' => $uuid])); // part of the caller's own change

        if (! $result['status']) {
            throw new \Exception($result['message'], $result['code']);
        }

        return true;
    }

    /**
     * Get file information by media_id
     *
     * @param  int  $mediaId  The media_id
     * @return array File information
     *
     * @throws \Exception
     */
    public function getFileInfo(int $mediaId): array
    {
        $media = MediaModel::find($mediaId);

        if (! $media) {
            throw new \Exception(__('messages.not_found', ['resource' => 'Media']), 404);
        }

        $result = app(MediaInfoService::class)->execute(['uuid' => $media->uuid]);

        if (! $result['status']) {
            throw new \Exception($result['message'], $result['code']);
        }

        return $result['data'];
    }

    /**
     * Get file information by UUID
     *
     * @param  string  $uuid  The UUID of the media
     * @return array File information
     *
     * @throws \Exception
     */
    public function getFileInfoByUuid(string $uuid): array
    {
        $result = app(MediaInfoService::class)->execute(['uuid' => $uuid]);

        if (! $result['status']) {
            throw new \Exception($result['message'], $result['code']);
        }

        return $result['data'];
    }

    /**
     * Get file response for viewing (inline)
     *
     * @param  int  $mediaId  The media_id
     * @return StreamedResponse|JsonResponse Response for viewing the file
     */
    public function getFileResponseForView(int $mediaId)
    {
        $media = MediaModel::find($mediaId);

        if (! $media) {
            return response()->json(Helpers::error(__('messages.not_found', ['resource' => 'Media']), 404), 404);
        }

        return app(MediaViewService::class)->execute(['uuid' => $media->uuid]);
    }

    /**
     * Get file response for viewing by UUID
     *
     * @param  string  $uuid  The UUID of the media
     * @return StreamedResponse|JsonResponse Response for viewing the file
     */
    public function getFileResponseForViewByUuid(string $uuid)
    {
        return app(MediaViewService::class)->execute(['uuid' => $uuid]);
    }

    /**
     * Get file response for downloading
     *
     * @param  int  $mediaId  The media_id
     * @return StreamedResponse|JsonResponse Response for downloading the file
     */
    public function getFileResponseForDownload(int $mediaId)
    {
        $media = MediaModel::find($mediaId);

        if (! $media) {
            return response()->json(Helpers::error(__('messages.not_found', ['resource' => 'Media']), 404), 404);
        }

        return app(MediaDownloadService::class)->execute(['uuid' => $media->uuid]);
    }

    /**
     * Get file response for downloading by UUID
     *
     * @param  string  $uuid  The UUID of the media
     * @return StreamedResponse|JsonResponse Response for downloading the file
     */
    public function getFileResponseForDownloadByUuid(string $uuid)
    {
        return app(MediaDownloadService::class)->execute(['uuid' => $uuid]);
    }

    /**
     * Get MediaModel by media_id
     *
     * @param  int  $mediaId  The media_id
     */
    public function getMediaById(int $mediaId): ?MediaModel
    {
        return MediaModel::find($mediaId);
    }

    /**
     * Get MediaModel by UUID
     *
     * @param  string  $uuid  The UUID
     */
    public function getMediaByUuid(string $uuid): ?MediaModel
    {
        return MediaModel::where('uuid', $uuid)->first();
    }
}
