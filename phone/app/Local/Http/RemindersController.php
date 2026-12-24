<?php

namespace App\Local\Http;

use App\Http\Controllers\Controller;
use App\Local\Reminders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/local/reminders/* (B5): the phone's reminders and what Android lets through, in every data mode. Reachable only from this app. */
class RemindersController extends Controller
{
    public function __construct(private Reminders $reminders) {}

    public function status(): JsonResponse
    {
        return $this->ok($this->reminders->status());
    }

    /** The whole plan of one family: schedules those, cancels the family's others. */
    public function plan(Request $request): JsonResponse
    {
        $request->validate(['family' => ['required', 'string'], 'plan' => ['present', 'array', 'max:200']]);

        return $this->ok($this->reminders->plan((string) $request->input('family'), (array) $request->input('plan')));
    }

    public function test(Request $request): JsonResponse
    {
        return $this->ok($this->reminders->test($request->boolean('alarm')));
    }

    public function requestNotifications(): JsonResponse
    {
        return $this->ok($this->reminders->requestNotifications());
    }

    public function openSettings(Request $request): JsonResponse
    {
        $request->validate(['page' => ['required', 'string']]);

        return $this->ok($this->reminders->openSettings((string) $request->input('page')));
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['status' => true, 'code' => 200, 'message' => 'OK', 'data' => $data]);
    }
}
