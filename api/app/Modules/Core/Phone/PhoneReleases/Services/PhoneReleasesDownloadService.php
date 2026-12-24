<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\Services\MediaDownloadService;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhoneReleasesDownloadService
{
    public function execute(string $version, Request $request, string $type = 'ota'): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        // Check global kill switch
        if (! SettingsModel::getSetting('phone_downloads_enabled', true)) {
            return response()->json(
                Helpers::error(__('messages.downloads_disabled'), 503),
                503
            );
        }

        $release = PhoneReleasesModel::active()
            ->where('version', $version)
            ->with(['apkMedia', 'otaMedia'])
            ->first();

        if (! $release) {
            return response()->json(
                Helpers::error(__('messages.not_found', ['resource' => 'Release']), 404),
                404
            );
        }

        $media = $type === 'apk' ? $release->apkMedia : $release->otaMedia;

        if (! $media) {
            return response()->json(
                Helpers::error($type === 'apk' ? __('messages.apk_not_available') : __('messages.ota_not_available'), 404),
                404
            );
        }

        // Delegate to Media download service (supports Range/ETag)
        return app(MediaDownloadService::class)->execute(['uuid' => $media->uuid], $request);
    }
}
