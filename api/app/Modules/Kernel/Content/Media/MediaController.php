<?php

namespace App\Modules\Kernel\Content\Media;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Content\Media\Services\MediaActivityListService;
use App\Modules\Kernel\Content\Media\Services\MediaCreateService;
use App\Modules\Kernel\Content\Media\Services\MediaDeleteCheckService;
use App\Modules\Kernel\Content\Media\Services\MediaDeleteService;
use App\Modules\Kernel\Content\Media\Services\MediaDownloadService;
use App\Modules\Kernel\Content\Media\Services\MediaInfoService;
use App\Modules\Kernel\Content\Media\Services\MediaListService;
use App\Modules\Kernel\Content\Media\Services\MediaViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
// [generator:region:custom-imports:start]
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

// [generator:region:custom-imports:end]

class MediaController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = MediaActivityListService::class;

    public function listMedia(Request $request)
    {
        $result = app(MediaListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(MediaListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createMedia(Request $request)
    {
        $result = app(MediaCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function deleteMedia(Request $request, $uuid)
    {
        $result = app(MediaDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckMedia(Request $request, $uuid)
    {
        $result = app(MediaDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    /**
     * View media file inline.
     *
     * GET /api/media/{uuid}/view
     *
     * @return StreamedResponse|JsonResponse
     *
     * @throws \Exception
     */
    public function viewMedia(string $uuid)
    {
        if ($refused = $this->mayOpen($uuid)) {
            return $refused;
        }
        try {
            return app(MediaViewService::class)->execute(['uuid' => $uuid]);
        } catch (ApplicationException $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 422, $e->getData()),
                422
            );
        } catch (ModelNotFoundException $e) {
            return response()->json(
                Helpers::error(__('messages.not_found', ['resource' => 'Record']), 404),
                404
            );
        } catch (\Exception $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 500),
                500
            );
        }
    }

    /**
     * Download media file. Supports HTTP Range requests (resumable/partial
     * downloads) and If-None-Match/ETag 304 responses when the client sends
     * a Request — both require $request to actually reach the service.
     *
     * GET /api/media/{uuid}/download
     *
     * @return StreamedResponse|JsonResponse
     *
     * @throws \Exception
     */
    public function downloadMedia(Request $request, string $uuid)
    {
        if ($refused = $this->mayOpen($uuid)) {
            return $refused;
        }
        try {
            return app(MediaDownloadService::class)->execute(['uuid' => $uuid], $request);
        } catch (ApplicationException $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 422, $e->getData()),
                422
            );
        } catch (ModelNotFoundException $e) {
            return response()->json(
                Helpers::error(__('messages.not_found', ['resource' => 'Record']), 404),
                404
            );
        } catch (\Exception $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 500),
                500
            );
        }
    }

    /**
     * Get media file info/metadata.
     *
     * GET /api/media/{uuid}/info
     *
     * @return JsonResponse
     *
     * @throws \Exception
     */
    public function getMediaInfo(string $uuid)
    {
        if ($refused = $this->mayOpen($uuid)) {
            return $refused;
        }
        try {
            $result = app(MediaInfoService::class)->execute(['uuid' => $uuid]);

            return response()->json($result, $result['code']);
        } catch (ApplicationException $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 422, $e->getData()),
                422
            );
        } catch (ModelNotFoundException $e) {
            return response()->json(
                Helpers::error(__('messages.not_found', ['resource' => 'Record']), 404),
                404
            );
        } catch (\Exception $e) {
            return response()->json(
                Helpers::error($e->getMessage(), 500),
                500
            );
        }
    }
    // [generator:region:custom-methods:end]

    /** Media.view, or the uploader of this file (a form's attachment): otherwise the same 403 as the permission middleware. */
    private function mayOpen(string $uuid): ?JsonResponse
    {
        if (Gate::allows('permission', ['Media.view'])) {
            return null;
        }
        $mine = MediaModel::query()->where('uuid', $uuid)->where('created_by_id', Auth::id())->exists();

        return $mine ? null : response()->json(['message' => __('You do not have the required permission: :permission', ['permission' => 'Media.view']), 'error_type' => 'permission_denied', 'data' => ['permission' => 'Media.view']], 403);
    }
}
