<?php

namespace App\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Downloads the latest GeoLite2-Country database from MaxMind (see
 * config/geoip.php) and atomically replaces the local copy GeoIpService
 * reads. Scheduled monthly in bootstrap/app.php's withSchedule() -- MaxMind
 * updates GeoLite2 roughly weekly, monthly is plenty for country-level
 * accuracy and keeps this off the critical path of anything user-facing.
 */
class UpdateGeoIpDatabaseCommand extends Command
{
    protected $signature = 'geoip:update';

    protected $description = 'Download the latest MaxMind GeoLite2-Country database';

    public function handle(): int
    {
        $licenseKey = config('geoip.license_key');
        if (! $licenseKey) {
            $this->warn('MAX_MIND_LICENSE_KEY is not set in .env -- skipping. Country resolution will stay disabled until it is.');

            return 0;
        }

        $targetPath = config('geoip.database_path');
        $tmpDir = sys_get_temp_dir().'/geoip-update-'.uniqid();
        $archivePath = "{$tmpDir}/GeoLite2-Country.tar.gz";

        @mkdir($tmpDir, 0755, true);
        @mkdir(dirname($targetPath), 0755, true);

        $this->info('Downloading GeoLite2-Country...');
        $response = Http::timeout(60)->get('https://download.maxmind.com/app/geoip_download', [
            'edition_id' => 'GeoLite2-Country',
            'license_key' => $licenseKey,
            'suffix' => 'tar.gz',
        ]);

        if (! $response->successful()) {
            $this->error("Download failed: HTTP {$response->status()}");
            $this->cleanup($tmpDir);

            return 1;
        }

        file_put_contents($archivePath, $response->body());

        // The archive contains a version-dated top-level folder
        // (GeoLite2-Country_YYYYMMDD/GeoLite2-Country.mmdb) -- extract, then
        // find the .mmdb wherever it landed rather than assuming the exact
        // folder name.
        exec('tar -xzf '.escapeshellarg($archivePath).' -C '.escapeshellarg($tmpDir), $output, $exitCode);
        if ($exitCode !== 0) {
            $this->error('Failed to extract the downloaded archive.');
            $this->cleanup($tmpDir);

            return 1;
        }

        $mmdbFiles = glob("{$tmpDir}/*/GeoLite2-Country.mmdb");
        if (empty($mmdbFiles)) {
            $this->error('Extracted archive did not contain a GeoLite2-Country.mmdb file.');
            $this->cleanup($tmpDir);

            return 1;
        }

        // rename() over the existing file is atomic on the same filesystem --
        // GeoIpService's cached Reader instance (a long-lived queue
        // worker/request) may still have the old file open via its inode;
        // an in-place overwrite could corrupt a read mid-flight, an atomic
        // replace cannot.
        rename($mmdbFiles[0], $targetPath);
        $this->cleanup($tmpDir);

        $this->info("GeoLite2-Country database updated at {$targetPath}.");

        return 0;
    }

    private function cleanup(string $dir): void
    {
        exec('rm -rf '.escapeshellarg($dir));
    }
}
