<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Helpers;

/**
 * GET /api/app/version: what the phone app compares its own version with, on every launch, before
 * sign-in. latest = the newest active release; minimum = the newest active mandatory one (a release that needs the
 * server changes it shipped with, so anything older no longer works); url = the Get the app page, which offers the
 * latest APK. Also what the app needs to update itself without leaving it: apk_url (the direct APK link of the latest
 * release, which supports Range so a download can resume), size (bytes) and changelog ([{type, description}]); url stays
 * for apps without the updater and for a phone that cannot install from the app. Also what the updater checks and
 * shows: sha256 (of the APK, which the phone verifies before it offers to install), version_code and minimum_code (the
 * numbers Android compares), and released_at (a date). All null (changelog []) while there is no release or downloads
 * are switched off (phone_downloads_enabled): the app then asks nothing. Also `bundle`, the latest release's
 * newest bundle update ({for_code, number, url, sha256, size, released_at, notes}), {for_code, number: 0, rollback: true}
 * when it was withdrawn, or null (an OTA file with no bundle number is not one).
 */
class AppVersionService
{
    public function execute(): array
    {
        $none = ['latest' => null, 'minimum' => null, 'url' => null, 'apk_url' => null, 'size' => null, 'sha256' => null, 'version_code' => null, 'minimum_code' => null, 'released_at' => null, 'changelog' => [], 'bundle' => null];
        if (! SettingsModel::getSetting('phone_downloads_enabled', true)) {
            return Helpers::success($none);
        }

        $latest = PhoneReleasesModel::active()->latestVersion()->with(['apkMedia', 'otaMedia', 'changelogEntries'])->first();
        if (! $latest) {
            return Helpers::success($none);
        }
        $mandatory = PhoneReleasesModel::active()->where('is_mandatory', true)->latestVersion()->first(['version', 'version_code']);

        return Helpers::success([
            'latest' => $latest->version,
            'minimum' => $mandatory?->version,
            'url' => $this->page(),
            'apk_url' => $latest->apkMedia ? url("/api/mobile/apk/download/{$latest->version}") : null,
            'size' => $latest->apkMedia ? (int) $latest->apkMedia->size : null,
            'sha256' => $latest->apkMedia?->sha256 ?: null,
            'version_code' => $latest->version_code,
            'minimum_code' => $mandatory?->version_code,
            'released_at' => $latest->created_at?->toDateString(),
            'changelog' => $latest->changelogEntries->map(fn ($e) => ['type' => $e->type, 'description' => $e->description])->values()->all(),
            'bundle' => $this->bundle($latest),
        ]);
    }

    /** the release's newest bundle update, its withdrawal, or null. */
    public function bundle(PhoneReleasesModel $release): ?array
    {
        $number = (int) $release->ota_number;
        if ($number < 1) {
            return null;
        }
        if (! $release->otaMedia) {
            return ['for_code' => $release->version_code, 'number' => 0, 'rollback' => true];
        }

        return [
            'for_code' => $release->version_code,
            'number' => $number,
            'url' => url("/api/mobile/ota/download/{$release->version}"),
            'sha256' => $release->otaMedia->sha256 ?: null,
            'size' => (int) $release->otaMedia->size,
            'released_at' => $release->otaMedia->created_at?->toDateString(),
            'notes' => array_values(array_filter((array) $release->ota_notes, 'is_string')),
        ];
    }

    /** The website's Get the app page: the web build is served from the same origin as FRONTEND_URL. */
    public function page(): string
    {
        return rtrim((string) (SettingsModel::getSetting('frontend_url') ?: url('/')), '/').'/app';
    }
}
