<?php

namespace App\Modules\Core\Phone\PhoneReleases;

use App\Http\Controllers\Controller;
use App\Modules\Core\Phone\PhoneReleases\Services\AppVersionService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesActivityListService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesCheckUpdateService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesCreateService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesDeleteCheckService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesDeleteService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesDownloadService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesEditService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesListService;
use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesViewService;
// [generator:region:custom-imports:start]
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Models\Concerns\HasActivityHistory;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

// [generator:region:custom-imports:end]

class PhoneReleasesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = PhoneReleasesActivityListService::class;

    public function listPhoneReleases(Request $request)
    {
        $result = app(PhoneReleasesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(PhoneReleasesListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createPhoneReleases(Request $request)
    {
        $result = app(PhoneReleasesCreateService::class)->execute($request->all(), [
            'apk_file' => $request->file('apk_file'),
            'ota_file' => $request->file('ota_file'),
        ]);

        return response()->json($result, $result['code']);
    }

    public function viewPhoneReleases($uuid)
    {
        $result = app(PhoneReleasesViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editPhoneReleases(Request $request, $uuid)
    {
        $result = app(PhoneReleasesEditService::class)->execute(
            $request->all(),
            array_merge(['uuid' => $uuid], [
                'apk_file' => $request->file('apk_file'),
                'ota_file' => $request->file('ota_file'),
            ])
        );

        return response()->json($result, $result['code']);
    }

    public function deletePhoneReleases(Request $request, $uuid)
    {
        $result = app(PhoneReleasesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckPhoneReleases(Request $request, $uuid)
    {
        $result = app(PhoneReleasesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]

    /**
     * The phone app's version check.
     *
     * GET /api/app/version
     */
    public function appVersion(): JsonResponse
    {
        $result = app(AppVersionService::class)->execute();

        // The phone app's web view must never reuse an old answer: a new release has to reach it.
        return response()->json($result, $result['code'])->header('Cache-Control', 'no-store');
    }

    /**
     * Check whether a phone app is on the latest version.
     *
     * GET /api/mobile/ota/check
     */
    public function checkUpdate(Request $request): JsonResponse
    {
        $result = app(PhoneReleasesCheckUpdateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Download the OTA bundle for a given version.
     *
     * GET /api/mobile/ota/download/{version}
     */
    public function download(Request $request, string $version): BinaryFileResponse|StreamedResponse|JsonResponse
    {
        return app(PhoneReleasesDownloadService::class)->execute($version, $request, 'ota');
    }

    /**
     * Download the APK for a given version.
     *
     * GET /api/mobile/apk/download/{version}
     */
    public function downloadApk(Request $request, string $version): BinaryFileResponse|StreamedResponse|JsonResponse
    {
        return app(PhoneReleasesDownloadService::class)->execute($version, $request, 'apk');
    }

    /**
     * Get public release info for the download page.
     *
     * GET /api/mobile/release/{version}
     */
    public function publicReleaseInfo(Request $request, string $version): JsonResponse
    {
        $release = PhoneReleasesModel::active()
            ->where('version', $version)
            ->with(['apkMedia', 'otaMedia', 'changelogEntries'])
            ->first();

        return $this->releaseInfoResponse($release);
    }

    /**
     * Same shape as publicReleaseInfo(), but resolves the newest active
     * release instead of requiring a caller to already know a version --
     * what a public download landing page needs (a phone app checking
     * for updates already knows its own version and uses checkUpdate()
     * instead).
     *
     * GET /api/mobile/release/latest
     *
     * Registered ABOVE /mobile/release/{version} in Routes/api.php --
     * Laravel matches routes in registration order, and "latest" would
     * otherwise be swallowed by that route's {version} segment.
     */
    public function latestReleaseInfo(Request $request): JsonResponse
    {
        $release = PhoneReleasesModel::active()
            ->latestVersion()
            ->with(['apkMedia', 'otaMedia', 'changelogEntries'])
            ->first();

        return $this->releaseInfoResponse($release);
    }

    private function releaseInfoResponse(?PhoneReleasesModel $release): JsonResponse
    {
        if (! $release) {
            return response()->json(
                Helpers::error(__('messages.not_found', ['resource' => 'Release']), 404),
                404
            );
        }

        $downloadsEnabled = SettingsModel::getSetting('phone_downloads_enabled', true);

        $data = [
            'version' => $release->version,
            'version_code' => $release->version_code,
            'changelog_entries' => $release->changelogEntries->map(fn ($entry) => [
                'type' => $entry->type,
                'description' => $entry->description,
            ])->values(),
            'is_active' => $release->is_active,
            'downloads_enabled' => (bool) $downloadsEnabled,
            'created_at' => $release->created_at,
            'apk' => $release->apkMedia ? [
                'download_url' => url("/api/mobile/apk/download/{$release->version}"),
                'file_size' => $release->apkMedia->size,
                'original_name' => $release->apkMedia->original_name,
            ] : null,
            'ota' => $release->otaMedia ? [
                'download_url' => url("/api/mobile/ota/download/{$release->version}"),
                'file_size' => $release->otaMedia->size,
                'original_name' => $release->otaMedia->original_name,
            ] : null,
        ];

        return response()->json(
            Helpers::success($data, __('messages.retrieved', ['resource' => 'Release'])),
            200
        );
    }

    /**
     * Full changelog history across every active release, newest first --
     * powers the phone app's dedicated Changelog page.
     *
     * GET /api/mobile/changelog
     */
    public function changelog(Request $request): JsonResponse
    {
        $releases = PhoneReleasesModel::active()
            ->orderByDesc('version_code')
            ->with('changelogEntries')
            ->get()
            ->map(fn (PhoneReleasesModel $release) => [
                'version' => $release->version,
                'version_code' => $release->version_code,
                'is_mandatory' => (bool) $release->is_mandatory,
                'created_at' => $release->created_at,
                'entries' => $release->changelogEntries->map(fn ($entry) => [
                    'type' => $entry->type,
                    'description' => $entry->description,
                ])->values(),
            ])
            ->values();

        return response()->json(
            Helpers::success($releases, __('messages.retrieved', ['resource' => 'Changelog'])),
            200
        );
    }
    // [generator:region:custom-methods:end]
}
