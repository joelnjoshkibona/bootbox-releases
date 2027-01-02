<?php

namespace App\Local;

use Generator;
use Illuminate\Validation\ValidationException;

/**
 * The backup's file, written and read a line at a time so its size never matters to memory. It is JSON with one entry on
 * each line: the header, the records, then each file as its name and its parts.
 */
class BackupFile
{
    public const FORMAT = 2;

    private const PART = 3 * 1024 * 1024;

    /** @param iterable<array> $records  @param iterable<array{id: string, name: string, mime: string, path: string}> $files */
    public static function write(string $path, array $header, iterable $records, iterable $files): int
    {
        $out = fopen($path, 'wb');
        $n = 0;
        $line = function (array $entry, bool $first) use ($out) {
            $text = ($first ? '' : ",\n").json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            abort_unless(fwrite($out, $text) === strlen($text), 507, 'This phone has no room left.');
        };
        fwrite($out, substr((string) json_encode(['format' => self::FORMAT] + $header, JSON_UNESCAPED_UNICODE), 0, -1).",\"records\":[\n");
        foreach ($records as $record) {
            $line($record, $n++ === 0);
        }
        fwrite($out, "\n],\"files\":[\n");
        $first = true;
        foreach ($files as $f) {
            $size = filesize($f['path']);
            $line(['id' => $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'size' => $size], $first);
            $first = false;
            for ($at = 0; $at < $size; $at += self::PART) {
                $line(['id' => $f['id'], 'at' => $at, 'data' => base64_encode((string) file_get_contents($f['path'], false, null, $at, self::PART))], false);
            }
        }
        $done = fwrite($out, "\n]}\n") === 4 && fflush($out);
        fclose($out);
        abort_unless($done, 507, 'This phone has no room left.');

        return $n;
    }

    /** Whether this is a file in this format, by its first line. */
    public static function is(string $path): bool
    {
        $in = fopen($path, 'rb');
        $head = (string) fgets($in, 4096);
        fclose($in);

        return str_starts_with($head, '{"format":'.self::FORMAT.',') && str_ends_with($head, "\"records\":[\n");
    }

    /** @return Generator<int, array{string, array}> ['records' | 'files', entry]; a file cut short is refused at its end */
    public static function read(string $path): Generator
    {
        $in = fopen($path, 'rb');
        try {
            fgets($in);
            $part = 'records';
            while (($line = fgets($in)) !== false) {
                $line = rtrim($line, "\n");
                if ($line === '') {
                    continue;
                }
                if ($part === 'records' && $line === '],"files":[') {
                    $part = 'files';
                } elseif ($part === 'files' && $line === ']}') {
                    return;
                } else {
                    $entry = json_decode(rtrim($line, ','), true);
                    is_array($entry) ? yield [$part, $entry] : self::damaged();
                }
            }
            self::damaged();
        } finally {
            fclose($in);
        }
    }

    public static function damaged(): never
    {
        throw ValidationException::withMessages(['file' => ['The backup is damaged: a part of it is missing.']]);
    }
}
