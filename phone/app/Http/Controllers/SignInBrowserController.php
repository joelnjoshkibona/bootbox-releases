<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Native\Mobile\Facades\Browser;

/**
 * Starts a sign-in method (Google) in the system's sign-in browser: the web view cannot, and a provider refuses to
 * sign in inside one. The address is made here from the API the app talks to and the method's name only, so this
 * route opens nothing else. The API sends the browser back to the app's deep link (<scheme>://login/<method>), which
 * the app opens at /login/<method>.
 */
class SignInBrowserController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $valid = $request->validate([
            'method' => ['required', 'string', 'regex:/^[a-z][a-z0-9_-]{0,30}$/'],
            // where to go once signed in: a path inside the app
            'redirect' => ['nullable', 'string', 'max:500', 'regex:/^\/(?!\/)[^\\\\]*$/'],
        ]);
        $api = rtrim((string) config('local.api_url'), '/');
        if (! preg_match('#^https?://#', $api)) {
            return response()->json(['message' => 'The app has no API to sign in with.'], 503);
        }

        $query = array_filter(['from' => 'phone', 'redirect' => $valid['redirect'] ?? null]);

        return response()->json(['opened' => Browser::auth("{$api}/auth/{$valid['method']}/redirect?".http_build_query($query))]);
    }
}
