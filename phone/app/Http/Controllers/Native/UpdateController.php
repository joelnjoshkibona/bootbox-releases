<?php

namespace App\Http\Controllers\Native;

use App\Update\InstalledBundle;
use App\Update\UpdateFeed;
use Blutrixx\DeviceUtils\Facades\AppLog;
use Blutrixx\MobileUpdater\Facades\MobileUpdater;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * updates from the download page, under /api/native/update. The interface only asks and shows: the address of the
 * APK and its SHA-256 never leave this server, and a download always uses the feed read here at that moment, so a page
 * cannot point the installer anywhere else. The download, its SHA-256 check and the installer are the
 * `nativephp-mobile-updater` plugin's; off the phone (a development server, the tests) the check works and the rest
 * says it needs the phone.
 *
 * the same for a bundle update (the app's own files for this APK): `check` says its state ('available', 'rollback',
 * 'current'), the installed and offered numbers, size and notes, never its address or hash; `bundle/download` reads the
 * feed again and hands them to the plugin; `bundle/restart` and `bundle/reset` pass through; `bundle/installed` says
 * which bundle runs (both update sources use it).
 */
class UpdateController extends Controller
{
    public function __construct(private readonly UpdateFeed $feed, private readonly InstalledBundle $bundles) {}

    private function onPhone(): bool
    {
        return function_exists('nativephp_call') && (bool) config('nativephp-internal.running');
    }

    /** The installed version: from the package on the phone, from the config elsewhere. */
    private function installed(): array
    {
        if ($this->onPhone()) {
            $v = MobileUpdater::checkVersion();
            $code = (int) ($v['versionCode'] ?? 0);
            if ($code > 0) {
                return ['name' => (string) ($v['version'] ?? ''), 'code' => $code];
            }
        }

        return ['name' => (string) config('nativephp.version'), 'code' => (int) config('nativephp.version_code')];
    }

    private function offer(): bool
    {
        return $this->onPhone() || (bool) config('app-update.offer_off_phone');
    }

    public function check(): JsonResponse
    {
        $installed = $this->installed();
        $mine = $this->bundles->read();
        $base = ['offer' => false, 'installed' => $installed, 'page' => $this->feed->page(), 'latest' => null, 'download' => ['ready' => false, 'inProgress' => false],
            'bundle' => ['state' => 'current', 'installed' => $mine['number'], 'number' => null, 'size' => null, 'notes' => [], 'queued' => false]];
        if (! $this->feed->enabled()) {
            return response()->json(['state' => 'off'] + $base);
        }
        try {
            $feed = $this->feed->read(config('nativephp.app_id'));
        } catch (Throwable $e) {
            $offline = $e instanceof ConnectionException;
            AppLog::warn('update', $offline ? 'check: no connection' : 'check: '.mb_substr($e->getMessage(), 0, 120));

            return response()->json(['state' => $offline ? 'offline' : 'error'] + $base);
        }
        $state = $this->feed->state($feed, $installed['code']);
        AppLog::info('update', "check: installed {$installed['code']}, latest {$feed['versionCode']}, minimum {$feed['minimumCode']}, {$state}");
        $download = $base['download'];
        if ($state !== 'current' && $this->onPhone()) {
            $s = MobileUpdater::checkDownloadStatus($feed['versionName']);
            $download = ['ready' => (bool) ($s['ready'] ?? false), 'inProgress' => (bool) ($s['inProgress'] ?? false)];
        }

        return response()->json(['state' => $state, 'offer' => $this->offer(), 'installed' => $installed, 'page' => $this->feed->page(), 'download' => $download,
            'bundle' => $this->bundleAnswer($feed['bundle'], $installed['code'], $mine['number']),
            'latest' => ['versionCode' => $feed['versionCode'], 'versionName' => $feed['versionName'], 'minimumCode' => $feed['minimumCode'],
                'size' => $feed['size'], 'date' => $feed['date'], 'notes' => $feed['notes'], 'changes' => $feed['changes']]]);
    }

    public function download(): JsonResponse
    {
        if (! $this->onPhone()) {
            return response()->json(['ok' => false, 'error' => 'phone'], 409);
        }
        try {
            $feed = $this->feed->read(config('nativephp.app_id'));
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'feed'], 502);
        }
        if ($this->feed->state($feed, $this->installed()['code']) === 'current') {
            return response()->json(['ok' => false, 'error' => 'current'], 409);
        }
        AppLog::info('update', "download started: {$feed['versionName']} (build {$feed['versionCode']}), {$feed['size']} bytes");

        return response()->json(['ok' => true, 'result' => MobileUpdater::download($feed['apk'], $feed['size'], $feed['sha256'], $feed['versionName'])]);
    }

    /** the feed's bundle for this app, without its address or hash; whether it is already queued for the next start. */
    private function bundleAnswer(?array $bundle, int $code, int $mine): array
    {
        $state = $this->feed->bundleState($bundle, $code, $mine);
        $queued = false;
        if ($state === 'available' && $this->onPhone()) {
            $queued = (bool) (MobileUpdater::checkBundleStatus($bundle['number'])['ready'] ?? false);
        }

        return ['state' => $state, 'installed' => $mine, 'number' => $state === 'available' ? $bundle['number'] : null,
            'size' => $state === 'available' ? $bundle['size'] : null, 'notes' => $state === 'available' ? $bundle['notes'] : [], 'queued' => $queued];
    }

    /** the bundle this app runs (0: the APK's own files) and what changed in it. */
    public function bundleInstalled(): JsonResponse
    {
        return response()->json($this->bundles->read());
    }

    /** downloads the feed's bundle for this app, read again here; the plugin checks its SHA-256 before queueing it. */
    public function bundleDownload(): JsonResponse
    {
        if (! $this->onPhone()) {
            return response()->json(['ok' => false, 'error' => 'phone'], 409);
        }
        try {
            $feed = $this->feed->read(config('nativephp.app_id'));
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'feed'], 502);
        }
        $b = $feed['bundle'];
        if ($this->feed->bundleState($b, $this->installed()['code'], $this->bundles->read()['number']) !== 'available') {
            return response()->json(['ok' => false, 'error' => 'current'], 409);
        }
        AppLog::info('update', "bundle {$b['number']} for build {$b['forCode']}: download started, {$b['size']} bytes");

        return response()->json(['ok' => true, 'result' => MobileUpdater::downloadBundle($b['url'], $b['sha256'], $b['number'], $b['size'])]);
    }

    /** restarts into a queued bundle (a new process applies it). */
    public function bundleRestart(): JsonResponse
    {
        if (! $this->onPhone()) {
            return response()->json(['ok' => false, 'error' => 'phone'], 409);
        }
        AppLog::info('update', 'restart into the queued bundle');

        return response()->json(['ok' => true, 'result' => MobileUpdater::restart()]);
    }

    /** back to the APK's own files at the next start (a withdrawn bundle, or Return to the installed version). */
    public function bundleReset(): JsonResponse
    {
        if (! $this->onPhone()) {
            return response()->json(['ok' => false, 'error' => 'phone'], 409);
        }
        AppLog::info('update', 'bundle reset: the APK\'s own files at the next start');

        return response()->json(['ok' => true, 'result' => MobileUpdater::resetBundle()]);
    }

    public function cancel(): JsonResponse
    {
        if ($this->onPhone()) {
            MobileUpdater::cancelDownload();
            AppLog::info('update', 'download canceled');
        }

        return response()->json(['ok' => true]);
    }

    public function install(): JsonResponse
    {
        if (! $this->onPhone()) {
            return response()->json(['ok' => false, 'error' => 'phone'], 409);
        }
        $r = MobileUpdater::installApk();
        AppLog::info('update', 'installer: '.(! empty($r['permissionRequired']) ? 'install permission needed' : ($r['status'] ?? 'failed')));

        return response()->json(['ok' => true, 'result' => $r]);
    }
}
