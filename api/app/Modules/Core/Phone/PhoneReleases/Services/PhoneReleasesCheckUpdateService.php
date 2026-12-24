<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Helpers;

class PhoneReleasesCheckUpdateService
{
    public function execute(array $data): array
    {
        // Check global kill switch
        if (! SettingsModel::getSetting('phone_downloads_enabled', true)) {
            return Helpers::success([
                'update_available' => false,
                'current_version' => $data['version'] ?? '0.0.0',
                'latest_version' => $data['version'] ?? '0.0.0',
                'downloads_disabled' => true,
            ], __('messages.downloads_disabled'));
        }

        $currentVersion = $data['version'] ?? '0.0.0';

        $latestRelease = PhoneReleasesModel::active()
            ->latestVersion()
            ->with(['apkMedia', 'otaMedia', 'changelogEntries'])
            ->first();

        if (! $latestRelease) {
            return Helpers::success([
                'update_available' => false,
                'current_version' => $currentVersion,
                'latest_version' => $currentVersion,
            ], 'No releases available');
        }

        $isNewer = $this->isNewer($latestRelease, $currentVersion, $data['version_code'] ?? null);

        if (! $isNewer) {
            return Helpers::success([
                'update_available' => false,
                'current_version' => $currentVersion,
                'latest_version' => $latestRelease->version,
                'latest_version_code' => (int) $latestRelease->version_code,
            ], 'App is up to date');
        }

        $response = [
            'update_available' => true,
            'current_version' => $currentVersion,
            'latest_version' => $latestRelease->version,
            'latest_version_code' => (int) $latestRelease->version_code,
            'mandatory' => (bool) $latestRelease->is_mandatory,
            'changelog_entries' => $latestRelease->changelogEntries->map(fn ($entry) => [
                'type' => $entry->type,
                'description' => $entry->description,
            ])->values(),
            // APK is always available
            'apk' => [
                'download_url' => url("/api/mobile/apk/download/{$latestRelease->version}"),
                'file_size' => $latestRelease->apkMedia->size ?? 0,
                'sha256' => $latestRelease->apkMedia->sha256 ?? null,
            ],
        ];

        // OTA is optional
        if ($latestRelease->hasOta()) {
            $response['ota'] = [
                'download_url' => url("/api/mobile/ota/download/{$latestRelease->version}"),
                'file_size' => $latestRelease->otaMedia->size ?? 0,
                'sha256' => $latestRelease->otaMedia->sha256 ?? null,
            ];
        }

        return Helpers::success($response, __('messages.update_available'));
    }

    /**
     * Prefer comparing version_code (a plain, guaranteed-increasing integer -- the
     * same signal Android's own package manager treats as authoritative for whether
     * an APK is an upgrade) over the semver `version` string. This matters for a
     * replace-in-place release (see PhoneReleasesEditService / the deploy tool's
     * create-or-replace flow): the version STRING is deliberately unchanged on a
     * replace, so version_compare() alone can never tell a device that already
     * installed the bad build about the fix -- but version_code always increases,
     * even on a replace, so comparing on it correctly re-notifies that device too.
     *
     * Falls back to the version-string comparison when the caller doesn't send
     * version_code at all -- an app build from before this field existed (see
     * nativephp-mobile-updater's CheckVersion) can't send what it doesn't have, and
     * should keep working exactly as it did before rather than being treated as
     * always up to date or always outdated. A version_code of 0 is the bridge's
     * "could not read" value (Android's PackageInfo lookup failed) and is treated
     * the same as not sent at all, not as a real code.
     */
    private function isNewer(PhoneReleasesModel $latestRelease, string $currentVersion, mixed $currentVersionCode): bool
    {
        if ($currentVersionCode !== null && is_numeric($currentVersionCode) && (int) $currentVersionCode > 0) {
            return (int) $latestRelease->version_code > (int) $currentVersionCode;
        }

        return version_compare($latestRelease->version, $currentVersion, '>');
    }
}
