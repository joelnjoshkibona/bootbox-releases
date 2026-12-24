<?php

namespace App\Modules\Core\Phone\PhoneReleases\Commands;

use App\Modules\Core\Phone\PhoneReleases\Services\PhoneReleasesCreateService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * publishes a signed APK as the newest active release, on the server itself (phone/scripts/release.sh copies the
 * file over SSH and runs this), through the same PhoneReleasesCreateService the releases screen uses: the version and
 * code must be new, there is at least one changelog line, and the file is stored by the Media module. The Get the app
 * page and GET /app/version pick it up at once.
 */
class PhonePublishCommand extends Command
{
    protected $signature = 'phone:publish {apk : Path to the signed .apk} {version : X.Y.Z, as NATIVEPHP_APP_VERSION} {code : NATIVEPHP_APP_VERSION_CODE}
        {--note=* : What changed, one line each (TYPE: text, TYPE one of NEW, IMPROVED, FIXED, SECURITY, ISSUE; NEW when left out)}
        {--mandatory : Older versions stop working: the app asks for the update and nothing else}';

    protected $description = 'Publish a signed phone app APK as the newest release';

    public function handle(): int
    {
        $path = (string) $this->argument('apk');
        if (! is_file($path)) {
            $this->error("No file at {$path}.");

            return self::FAILURE;
        }
        $notes = array_map(function (string $line) {
            [$type, $text] = preg_match('/^(NEW|IMPROVED|FIXED|SECURITY|ISSUE):\s*(.+)$/', $line, $m) ? [$m[1], $m[2]] : ['NEW', $line];

            return ['type' => $type, 'description' => trim($text)];
        }, (array) $this->option('note'));

        Auth::setUser(UsersModel::query()->findOrFail((int) UsersModel::DEVELOPER));
        try {
            $result = $this->create($path, $notes);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (($result['code'] ?? 500) !== 201) {
            $this->error($result['message'] ?? 'The release was not saved.');
            foreach ((array) ($result['errors'] ?? []) as $field => $messages) {
                $this->line("  {$field}: ".implode(' ', (array) $messages));
            }

            return self::FAILURE;
        }
        $this->info('Published '.$this->argument('version').' ('.$this->argument('code').')'.($this->option('mandatory') ? ', mandatory' : '').'.');

        return self::SUCCESS;
    }

    /** Through the releases screen's own service: the same checks and the same storage. */
    private function create(string $path, array $notes): array
    {
        return app(PhoneReleasesCreateService::class)->execute([
            'version' => (string) $this->argument('version'),
            'version_code' => (int) $this->argument('code'),
            'is_active' => true,
            'is_mandatory' => (bool) $this->option('mandatory'),
            'changelog_entries' => json_encode($notes),
        ], ['apk_file' => new UploadedFile($path, basename($path), 'application/vnd.android.package-archive', null, true)]);
    }
}
