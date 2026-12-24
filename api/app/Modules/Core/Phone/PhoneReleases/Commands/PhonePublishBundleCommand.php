<?php

namespace App\Modules\Core\Phone\PhoneReleases\Commands;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * publishes a bundle update (the phone app's own Laravel files, no new APK) for the active release with this
 * version code, on the server itself (phone/scripts/release.sh --bundle copies the zip over SSH and runs this). The zip
 * must be built for that APK: its `.version` ends in `b<code>` (NativePHP undoes a bundle whose identity differs) and its
 * `bundle.json` carries this code and the next number. The file becomes the release's OTA file and GET /app/version
 * offers it at once (AppVersionService::bundle()). --rollback withdraws the newest bundle: phones on it go back to the
 * APK's own files at their next restart.
 */
class PhonePublishBundleCommand extends Command
{
    protected $signature = 'phone:publish-bundle {code : The APK version code the bundle is for} {zip? : Path to the bundle zip}
        {--note=* : What changed, one line each}
        {--rollback : Withdraw the newest bundle for this code}';

    protected $description = 'Publish (or withdraw) a bundle update for the phone app release with this version code';

    public function handle(): int
    {
        $code = (int) $this->argument('code');
        $release = PhoneReleasesModel::active()->where('version_code', $code)->with('otaMedia')->first();
        if (! $release) {
            $this->error("No active release with version code {$code}.");

            return self::FAILURE;
        }
        Auth::setUser(UsersModel::query()->findOrFail((int) UsersModel::DEVELOPER));

        if ($this->option('rollback')) {
            return $this->withdraw($release);
        }

        $path = (string) $this->argument('zip');
        if ($path === '' || ! is_file($path)) {
            $this->error("No bundle zip at {$path}.");

            return self::FAILURE;
        }
        $problem = $this->check($path, $release);
        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        $number = (int) $release->ota_number + 1;
        $notes = array_values(array_filter(array_map('trim', (array) $this->option('note'))));
        DB::transaction(function () use ($release, $path, $number, $notes) {
            $old = $release->ota_media_id;
            $mediaId = app(MediaService::class)->createFile(new UploadedFile($path, basename($path), 'application/zip', null, true), Auth::id());
            $release->forceFill(['ota_media_id' => $mediaId, 'ota_number' => $number, 'ota_notes' => $notes, 'updated_by_id' => Auth::id()])->save();
            if ($old && $old !== $mediaId) {
                app(MediaService::class)->deleteFile((int) $old, [[PhoneReleasesModel::TABLE, $release->id]]);
            }
        });
        $this->info("Published bundle {$number} for {$release->version} ({$code}).");

        return self::SUCCESS;
    }

    /** Why this zip is not a bundle for this release, or null. */
    private function check(string $path, PhoneReleasesModel $release): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return 'The bundle is not a zip.';
        }
        $version = trim((string) $zip->getFromName('.version'));
        $meta = json_decode((string) $zip->getFromName('bundle.json'), true);
        $hasVendor = $zip->locateName('vendor/autoload.php') !== false;
        $zip->close();

        $expected = $release->version.'b'.$release->version_code;
        if ($version !== $expected) {
            return "The bundle is built for {$version}, not {$expected}: NativePHP would put the APK's own files back.";
        }
        if (! is_array($meta) || (int) ($meta['code'] ?? 0) !== (int) $release->version_code || (int) ($meta['bundle'] ?? 0) !== (int) $release->ota_number + 1) {
            return 'bundle.json must name code '.$release->version_code.' and bundle '.((int) $release->ota_number + 1).'.';
        }
        if (! $hasVendor) {
            return 'The bundle has no vendor/: it is not the app\'s whole Laravel.';
        }

        return null;
    }

    private function withdraw(PhoneReleasesModel $release): int
    {
        if ((int) $release->ota_number < 1 || ! $release->ota_media_id) {
            $this->error('This release has no bundle to withdraw.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($release) {
            $old = (int) $release->ota_media_id;
            $release->forceFill(['ota_media_id' => null, 'updated_by_id' => Auth::id()])->save();
            app(MediaService::class)->deleteFile($old, [[PhoneReleasesModel::TABLE, $release->id]]);
        });
        $this->info("Withdrew bundle {$release->ota_number} of {$release->version} ({$release->version_code}): phones on it go back to the APK's own files.");

        return self::SUCCESS;
    }
}
