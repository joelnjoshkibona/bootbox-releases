<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Native\Mobile\Facades\Share;

/**
 * Gives a file to Android's own share list: a record's photo or PDF from the file viewer. The web view cannot hand a
 * file to the share list, so the web posts it here (the app's own server, reachable only from this app) and the shell
 * shares it with the native Share. Only a PDF or an image (PNG, JPEG, WebP) is taken, its type read from its content,
 * never from its name; what was shared is deleted a day later.
 */
class ShareFileController extends Controller
{
    private const MAX_KB = 8192;

    /** What may be shared: its type by the file's first bytes, and the extension it gets. */
    private const KINDS = [
        'pdf' => ['%PDF-'],
        'png' => ["\x89PNG"],
        'jpg' => ["\xFF\xD8\xFF"],
        'webp' => ['RIFF'],
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KB],
            'title' => ['nullable', 'string', 'max:100'],
        ]);

        // the type is read from the content, never from the name the web gave
        $head = (string) file_get_contents($request->file('file')->getPathname(), false, null, 0, 12);
        $ext = null;
        foreach (self::KINDS as $kind => $starts) {
            foreach ($starts as $start) {
                if (str_starts_with($head, $start) && ($kind !== 'webp' || substr($head, 8, 4) === 'WEBP')) {
                    $ext ??= $kind;
                }
            }
        }
        if ($ext === null) {
            return response()->json(['message' => 'The file is not a PDF or an image.', 'errors' => ['file' => ['The file must be a PDF or an image.']]], 422);
        }

        $dir = storage_path('app/shared');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        foreach (glob($dir.'/*') ?: [] as $old) {
            if (is_file($old) && filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }

        // the name is the file's (Quote-QT-0001.pdf), cleaned to letters, digits and . _ -, ending as its type does
        $stem = preg_replace('/[^A-Za-z0-9._-]/', '', pathinfo((string) $request->file('file')->getClientOriginalName(), PATHINFO_FILENAME));
        $name = ($stem !== '' ? substr($stem, 0, 60) : 'file').'.'.$ext;
        $file = $request->file('file')->move($dir, $name);

        $title = (string) ($request->input('title') ?: $name); // a caller with no title shares under the file's name
        Share::file($title, $title, $file->getPathname());

        return response()->json(['shared' => true]);
    }
}
