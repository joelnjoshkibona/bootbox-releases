<?php

namespace App\Local\Http;

use App\Http\Controllers\Controller;
use App\Local\Trail\LocationSource;
use App\Local\Trail\Trail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/local/trail/*: recording where the phone goes and the trail it keeps, in every data mode. Answers 404
 * unless the app switched the trail on (APP_LOCATION_TRAIL). Reachable only from this app; positions leave only
 * towards the app's own screen.
 */
class TrailController extends Controller
{
    public function __construct(private Trail $trail)
    {
        abort_unless(Trail::enabled(), 404);
    }

    public function status(): JsonResponse
    {
        return $this->ok($this->trail->status());
    }

    public function permission(Request $request): JsonResponse
    {
        return $this->ok($this->trail->askPermission($request->boolean('all_the_time')));
    }

    public function start(Request $request): JsonResponse
    {
        [$title, $text] = $this->notification($request);

        return $this->ok($this->trail->start($title, $text));
    }

    public function stop(): JsonResponse
    {
        return $this->ok($this->trail->stop());
    }

    /** When the app opens or returns: resume what Android stopped, then read the buffer. */
    public function wake(Request $request): JsonResponse
    {
        [$title, $text] = $this->notification($request);

        return $this->ok($this->trail->wake($title, $text));
    }

    public function day(Request $request): JsonResponse
    {
        $v = $request->validate(['from' => ['required', 'integer', 'min:0'], 'to' => ['required', 'integer', 'gt:from']]);
        abort_if(3 * 86_400_000 < $v['to'] - $v['from'], 422, 'One day at a time.');
        $this->trail->ingest();

        return $this->ok($this->trail->day((int) $v['from'], (int) $v['to']));
    }

    public function delete(): JsonResponse
    {
        $this->trail->delete();

        return $this->ok($this->trail->status());
    }

    /** Signing out of this phone. */
    public function forget(): JsonResponse
    {
        $this->trail->forget();

        return $this->ok(null);
    }

    public function openSettings(Request $request, LocationSource $source): JsonResponse
    {
        $v = $request->validate(['page' => ['required', 'in:location,app']]);

        return $this->ok($source->openSettings($v['page']));
    }

    /** The words of Android's ongoing notification, in the user's language (the interface sends them). */
    private function notification(Request $request): array
    {
        $v = $request->validate(['title' => ['nullable', 'string', 'max:80'], 'text' => ['nullable', 'string', 'max:160']]);

        return [$v['title'] ?? 'Recording where this phone goes', $v['text'] ?? 'Positions stay on this phone.'];
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['status' => true, 'code' => 200, 'message' => 'OK', 'data' => $data]);
    }
}
