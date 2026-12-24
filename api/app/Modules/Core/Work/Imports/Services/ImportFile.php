<?php

namespace App\Modules\Core\Work\Imports\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * An uploaded file to import, kept privately under a token until it is imported (or a day has passed, unless a request holds it): only the
 * user who uploaded it, in the same organization and module, may use the token. It reads as headers and rows.
 */
final class ImportFile
{
    public const DISK = 'local';

    public const MAX_KB = 10240;

    public const ROWS_LIMIT = 10000;

    /** @param  list<string>  $headers  @param  list<list<string>>  $rows */
    private function __construct(public readonly string $token, public readonly string $name, public readonly array $headers, public readonly array $rows) {}

    public static function rowsLimit(): int
    {
        return max(1, min(100000, (int) SettingsModel::getSetting('import_rows_limit', self::ROWS_LIMIT)));
    }

    /** Keeps $file for $module and reads it; refused (in words) when it cannot be read or holds too many rows. */
    public static function keep(UploadedFile $file, string $module, ?int $organizationId): self
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            throw new ApplicationException(__('imports.wrongType'));
        }
        if ($file->getSize() > self::MAX_KB * 1024) {
            throw new ApplicationException(__('imports.tooBig', ['mb' => self::MAX_KB / 1024]));
        }
        self::prune(); // files never imported go after a day
        $token = (string) Str::uuid();
        $name = trim(str_replace(['/', '\\', "\0"], '-', $file->getClientOriginalName())) ?: 'import.'.$extension;
        $disk = Storage::disk(self::DISK);
        $disk->putFileAs(self::folder($token), $file, 'file.'.$extension);
        $disk->put(self::folder($token).'/about.json', json_encode(['user_id' => (int) Auth::id(), 'organization_id' => $organizationId, 'module' => $module, 'name' => $name, 'extension' => $extension]));
        try {
            return self::open($token, $module, $organizationId);
        } catch (\Throwable $e) {
            self::forget($token);

            throw $e;
        }
    }

    /** The kept file, if $token is the user's own for this module and organization. */
    public static function open(string $token, string $module, ?int $organizationId): self
    {
        $disk = Storage::disk(self::DISK);
        $about = Str::isUuid($token) ? json_decode((string) $disk->get(self::folder($token).'/about.json'), true) : null;
        if (! is_array($about) || (int) $about['user_id'] !== (int) Auth::id() || $about['module'] !== $module || ($about['organization_id'] ?? null) !== $organizationId) {
            throw new ApplicationException(__('imports.gone'));
        }
        [$headers, $rows] = self::read($disk->path(self::folder($token).'/file.'.$about['extension']), (string) $about['extension']);
        if ($headers === [] || $rows === []) {
            throw new ApplicationException(__('imports.empty'));
        }
        if (count($rows) > self::rowsLimit()) {
            throw new ApplicationException(__('imports.tooMany', ['n' => number_format(count($rows)), 'limit' => number_format(self::rowsLimit())]));
        }

        return new self($token, (string) $about['name'], $headers, $rows);
    }

    public static function forget(string $token): void
    {
        if (Str::isUuid($token)) {
            Storage::disk(self::DISK)->deleteDirectory(self::folder($token));
        }
    }

    /** A request waits with this file: it is kept until the request is decided (forget()), not a day. */
    public static function hold(string $token): void
    {
        if (Str::isUuid($token) && Storage::disk(self::DISK)->exists(self::folder($token).'/about.json')) {
            Storage::disk(self::DISK)->put(self::folder($token).'/held', '1');
        }
    }

    /** Files kept longer than a day (never imported, and in no open request) are deleted. */
    public static function prune(): int
    {
        $disk = Storage::disk(self::DISK);
        $gone = 0;
        foreach ($disk->directories('imports') as $dir) {
            if (! $disk->exists($dir.'/held') && $disk->lastModified($dir.'/about.json') < now()->subDay()->getTimestamp()) {
                $disk->deleteDirectory($dir);
                $gone++;
            }
        }

        return $gone;
    }

    /** @return array<string, string> one row as header => cell */
    public function row(int $i): array
    {
        return array_combine($this->headers, $this->rows[$i]);
    }

    private static function folder(string $token): string
    {
        return 'imports/'.$token;
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private static function read(string $path, string $extension): array
    {
        if (in_array($extension, ['csv', 'txt'], true)) {
            $text = (string) file_get_contents($path);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
            $first = strtok($text, "\n") ?: '';
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $handle = fopen('php://temp', 'r+');
            fwrite($handle, $text);
            rewind($handle);
            $all = [];
            while (($line = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $all[] = $line;
            }
            fclose($handle);
        } else {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $all = $reader->load($path)->getActiveSheet()->toArray(null, true, true, false);
        }
        $headers = array_map(fn ($h) => trim((string) $h), (array) array_shift($all));
        while ($headers !== [] && end($headers) === '') {
            array_pop($headers);
        }
        $rows = [];
        foreach ($all as $line) {
            $cells = array_map(fn ($c) => trim((string) $c), array_slice(array_pad((array) $line, count($headers), ''), 0, count($headers)));
            if (array_filter($cells, fn ($c) => $c !== '') !== []) {
                $rows[] = $cells;
            }
        }

        return [$headers, $rows];
    }
}
