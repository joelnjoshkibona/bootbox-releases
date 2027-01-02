<?php

namespace App\Local\Http;

use App\Http\Controllers\Controller;
use App\Local\LocalFiles;
use App\Local\Pieces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Large files between the screen and the phone's store, a piece at a time both ways (ui/src/app/data/pieces.ts). */
class PiecesController extends Controller
{
    /** The largest file a record keeps, and the most that is read at once. */
    public const MAX = 50 * 1024 * 1024;

    public const PART = 4 * 1024 * 1024;

    public function put(Request $request, string $key, Pieces $pieces): JsonResponse
    {
        $valid = $request->validate(['at' => ['required', 'integer', 'min:0'], 'data' => ['required', 'string']]);

        return $this->ok(['size' => $pieces->put($key, $valid['at'], (string) base64_decode($valid['data'], true))]);
    }

    /** The pieces become one of the phone's files. */
    public function keep(Request $request, string $key, Pieces $pieces, LocalFiles $files): JsonResponse
    {
        $valid = $request->validate(['name' => ['required', 'string', 'max:255'], 'mime' => ['required', 'string', 'max:120'], 'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX]]);

        return $this->ok(['ref' => $files->adopt($valid['name'], $valid['mime'], $pieces->whole($key, $valid['size']))], 201);
    }

    /** A part of a kept file, from `at`; an empty one is the end. */
    public function part(Request $request, string $id, LocalFiles $files): Response
    {
        $path = $files->whereIs(LocalFiles::PREFIX.$id);
        abort_if($path === null, 404, 'Not on this phone.');

        return response((string) file_get_contents($path, false, null, max(0, $request->integer('at')), self::PART), 200, ['Content-Type' => $files->mimeOf(LocalFiles::PREFIX.$id), 'Cache-Control' => 'no-store']);
    }

    private function ok(array $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'code' => $code, 'message' => 'OK', 'data' => $data], $code);
    }
}
