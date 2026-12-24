<?php

namespace App\Update;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * the update feed, latest.json on the product's public download page, and how the installed app compares with it.
 *
 * The feed is a public file, so the request carries nothing about the user or the phone. Android refuses an APK that is
 * not signed with this app's key and the updater plugin checks the SHA-256, so a wrong feed cannot install a foreign app;
 * the feed is still checked here for shape, and for naming this app.
 *
 *   { "app": "com.example.app", "versionCode": 12, "versionName": "1.2.0", "minimumCode": 1,
 *     "apk": "https://github.com/<owner>/<repo>/releases/download/v1.2.0/<slug>-1.2.0.apk",
 *     "sha256": "<64 hex>", "size": 41546986, "date": "2026-11-14", "notes": "One line.",
 *     "changes": [{ "type": "NEW", "text": "…" }],
 *     "bundle": { "forCode": 12, "number": 2, "url": "https://…/v1.2.0-bundle2/<slug>-1.2.0-bundle2.zip", "sha256": "<64 hex>",
 *                 "size": 11000000, "date": "2026-11-26", "notes": ["One line."] } }
 *
 * `bundle` is an optional bundle update (the app's own files for the APK with code `forCode`); `{ forCode, number: 0,
 * rollback: true }` withdraws the bundles of that code. A bundle that is not well formed is ignored, the APK part still read.
 */
class UpdateFeed
{
    /** The kinds of change a release lists (the same five as server releases). */
    public const TYPES = ['NEW', 'IMPROVED', 'FIXED', 'SECURITY', 'ISSUE'];

    public function url(): string
    {
        return (string) config('app-update.feed');
    }

    public function enabled(): bool
    {
        return $this->secure($this->url());
    }

    /** https, or plain http on a development build (a feed and APK served from the developer's machine); a release needs https. */
    private function secure(string $url): bool
    {
        return str_starts_with($url, 'https://') || (app()->environment(['local', 'testing']) && str_starts_with($url, 'http://'));
    }

    /** The page a user opens in a browser to install by hand: set, or the feed's folder. */
    public function page(): string
    {
        $page = (string) config('app-update.page');

        return $page !== '' ? $page : preg_replace('#/[^/]*$#', '/', $this->url());
    }

    /**
     * The feed, never from a cache (a query parameter and no-store), checked for shape. `$appId` is the installed app's id:
     * a feed for another app is refused.
     *
     * @return array{versionCode:int, versionName:string, minimumCode:int, apk:string, sha256:string, size:int, date:?string, notes:?string, changes:list<array{type:string,text:string}>}
     */
    public function read(?string $appId = null): array
    {
        $r = Http::timeout(8)->withHeaders(['Cache-Control' => 'no-cache, no-store'])->acceptJson()->get($this->url(), ['t' => time()]);
        if (! $r->successful()) {
            throw new RuntimeException('feed answered '.$r->status());
        }
        $j = $r->json();
        if (! is_array($j)) {
            throw new RuntimeException('feed is not JSON');
        }
        $code = $j['versionCode'] ?? null;
        $name = $j['versionName'] ?? null;
        $apk = $j['apk'] ?? null;
        $sha = $j['sha256'] ?? null;
        $size = $j['size'] ?? null;
        if (! is_int($code) || $code < 1 || ! is_string($name) || $name === '' || ! is_string($apk) || ! $this->secure($apk)
            || ! is_string($sha) || ! preg_match('/^[a-f0-9]{64}$/i', $sha) || ! is_int($size) || $size < 1) {
            throw new RuntimeException('feed is missing a field or has a wrong one');
        }
        if ($appId && isset($j['app']) && $j['app'] !== $appId) {
            throw new RuntimeException('feed is for another app');
        }
        $min = isset($j['minimumCode']) && is_int($j['minimumCode']) && $j['minimumCode'] >= 1 ? $j['minimumCode'] : 1;
        $changes = [];
        foreach (is_array($j['changes'] ?? null) ? $j['changes'] : [] as $c) {
            if (is_array($c) && in_array($c['type'] ?? null, self::TYPES, true) && is_string($c['text'] ?? null) && $c['text'] !== '') {
                $changes[] = ['type' => $c['type'], 'text' => mb_substr($c['text'], 0, 300)];
            }
        }

        return [
            'versionCode' => $code, 'versionName' => $name, 'minimumCode' => $min, 'apk' => $apk, 'sha256' => strtolower($sha), 'size' => $size,
            'date' => is_string($j['date'] ?? null) ? $j['date'] : null,
            'notes' => is_string($j['notes'] ?? null) ? mb_substr($j['notes'], 0, 600) : null,
            'changes' => array_slice($changes, 0, 20),
            'bundle' => $this->bundle($j['bundle'] ?? null),
        ];
    }

    /**
     * the feed's bundle, checked for shape, or null.
     *
     * @return array{forCode:int, number:int, rollback:bool, url:?string, sha256:?string, size:?int, date:?string, notes:list<string>}|null
     */
    private function bundle(mixed $b): ?array
    {
        if (! is_array($b) || ! is_int($b['forCode'] ?? null) || $b['forCode'] < 1) {
            return null;
        }
        if (($b['rollback'] ?? false) === true) {
            return ['forCode' => $b['forCode'], 'number' => 0, 'rollback' => true, 'url' => null, 'sha256' => null, 'size' => null, 'date' => null, 'notes' => []];
        }
        $number = $b['number'] ?? null;
        $url = $b['url'] ?? null;
        $sha = $b['sha256'] ?? null;
        $size = $b['size'] ?? null;
        if (! is_int($number) || $number < 1 || ! is_string($url) || ! $this->secure($url) || ! is_string($sha) || ! preg_match('/^[a-f0-9]{64}$/i', $sha) || ! is_int($size) || $size < 1) {
            return null;
        }
        $notes = array_values(array_filter(is_array($b['notes'] ?? null) ? $b['notes'] : [], fn ($n) => is_string($n) && $n !== ''));

        return ['forCode' => $b['forCode'], 'number' => $number, 'rollback' => false, 'url' => $url, 'sha256' => strtolower($sha), 'size' => $size,
            'date' => is_string($b['date'] ?? null) ? $b['date'] : null, 'notes' => array_map(fn ($n) => mb_substr($n, 0, 300), array_slice($notes, 0, 20))];
    }

    /**
     * what the feed's bundle means for this app: 'available' (newer, for this APK), 'rollback' (withdrawn while this
     * app runs one), else 'current'. A bundle for another APK code is never offered.
     */
    public function bundleState(?array $bundle, int $installedCode, int $installedBundle): string
    {
        if ($bundle === null || $bundle['forCode'] !== $installedCode) {
            return 'current';
        }
        if ($bundle['rollback']) {
            return $installedBundle > 0 ? 'rollback' : 'current';
        }

        return $bundle['number'] > $installedBundle ? 'available' : 'current';
    }

    /** 'required' below minimumCode (Later cannot put it off), 'available' below versionCode, else 'current'. */
    public function state(array $feed, int $installedCode): string
    {
        if ($installedCode < $feed['minimumCode']) {
            return 'required';
        }

        return $feed['versionCode'] > $installedCode ? 'available' : 'current';
    }
}
