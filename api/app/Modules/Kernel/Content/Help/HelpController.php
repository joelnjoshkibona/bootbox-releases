<?php

namespace App\Modules\Kernel\Content\Help;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Content\Help\Services\HelpArticlesService;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HelpController extends Controller
{
    public function index(Request $request, HelpArticlesService $help): JsonResponse
    {
        $valid = $request->validate(['lang' => ['nullable', 'string', 'max:5'], 'screen' => ['nullable', 'string', 'max:80'], 'q' => ['nullable', 'string', 'max:120']]);

        return response()->json(Helpers::success($help->index($valid['lang'] ?? app()->getLocale(), $valid['screen'] ?? null, $valid['q'] ?? null)));
    }

    public function show(Request $request, string $id, HelpArticlesService $help): JsonResponse
    {
        $article = $help->find($id, (string) $request->query('lang', app()->getLocale()));
        abort_if($article === null, 404);

        return response()->json(Helpers::success($article));
    }

    /** A marked picture of an article (fetched by the app with the session, like a media file). */
    public function shot(string $file, HelpArticlesService $help): BinaryFileResponse
    {
        $path = $help->shot($file);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }
}
