<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Access\Auth\Services\Auth\IssueSessionService;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Access\Auth\SignIn\SignInMethod;
use App\Modules\Kernel\Access\Auth\SignIn\SignInMethods;
use App\Modules\Kernel\Access\Auth\SignIn\SignInRefused;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sign-in methods besides a password (Google first): the browser goes to the provider with a state kept 10 minutes
 * and used once; on its way back the method gives the verified email, which must be an active user's or an open
 * invitation's (a method never makes an account; an invited user is activated). The web app then gets a one-time
 * code (60 seconds) in the address fragment, which it swaps for the usual session: no token travels in an address.
 * A method's sign-in is complete by itself: no second step.
 *
 * Started on the phone (`from=phone`), it comes back to the phone app's deep link instead (`<scheme>://login/<method>`,
 * config app.phone_sign_in_scheme), which the phone opens at /login/<method>. A deep link keeps no address fragment,
 * so there the one-time code is in the query; it is still good for 60 seconds and once only.
 */
class SignInMethodsController extends Controller
{
    public function methods(Request $request): JsonResponse
    {
        if ($request->query('from') === 'phone' && $this->phoneScheme() === null) {
            return response()->json(Helpers::success([])); // the phone has nowhere to come back to
        }

        return response()->json(Helpers::success(array_values(array_map(fn (SignInMethod $m) => ['key' => $m->key(), 'label' => $m->label()], app(SignInMethods::class)->enabled()))));
    }

    public function show(string $method): JsonResponse
    {
        return response()->json(Helpers::success(['enabled' => app(SignInMethods::class)->find($method) !== null]));
    }

    public function redirect(Request $request, string $method): RedirectResponse
    {
        $m = $this->method($method);
        $phone = $request->query('from') === 'phone';
        if ($phone && $this->phoneScheme() === null) {
            abort(404);
        }
        $state = Str::random(40);
        Cache::put("sign_in_state:{$state}", ['method' => $m->key(), 'redirect' => $this->safePath($request->query('redirect')), 'phone' => $phone], now()->addMinutes(10));

        return redirect()->away($m->redirect($state));
    }

    public function callback(Request $request, string $method): RedirectResponse
    {
        $m = $this->method($method);
        $state = Cache::pull('sign_in_state:'.(string) $request->query('state', ''));
        $redirect = is_array($state) ? ($state['redirect'] ?? null) : null;
        $back = is_array($state) && ($state['phone'] ?? false) && $this->phoneScheme() !== null
            ? fn (string $path, ?string $redirect = null, array $params = []) => $this->phone($path, $redirect, $params)
            : fn (string $path, ?string $redirect = null, array $params = []) => $this->web($path, $redirect, $params);
        try {
            if (! is_array($state) || ($state['method'] ?? null) !== $m->key()) {
                throw new SignInRefused('failed'); // unknown, expired or used once already
            }
            $user = $this->user($m->resolve($request));
        } catch (SignInRefused $e) {
            Log::info("Sign-in with {$m->key()} refused: {$e->reason}");
            if ($e->reason === 'canceled') {
                return redirect()->away($back('/login', $redirect));
            }

            return redirect()->away($back("/login/{$m->key()}", $redirect, array_filter(['error' => $e->reason, 'email' => $e->email])));
        }
        $code = Str::random(48);
        Cache::put("sign_in_code:{$code}", ['user_id' => $user->id, 'method' => $m->key()], now()->addSeconds(60));
        Log::info("Sign-in with {$m->key()}: user #{$user->id}");

        return redirect()->away($back("/login/{$m->key()}", $redirect, ['code' => $code]));
    }

    public function exchange(Request $request, string $method): JsonResponse
    {
        $m = $this->method($method);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:100']])['code'];
        $kept = Cache::pull("sign_in_code:{$code}");
        $user = is_array($kept) && ($kept['method'] ?? null) === $m->key() ? UsersModel::find($kept['user_id']) : null;
        if (! $user || (string) $user->status_id !== StatusesModel::ACTIVE) {
            return response()->json(Helpers::error(__('auth.sign_in_failed'), 422), 422);
        }

        return response()->json(Helpers::success(['next' => 'done'] + app(IssueSessionService::class)->process($user, true, false, null, $m->key()), 'Signed in'));
    }

    /** The active user with this email; an invited one is activated. Anyone else is refused. */
    private function user(string $email): UsersModel
    {
        $user = UsersModel::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && (string) $user->status_id === StatusesModel::ACTIVE) {
            return $user;
        }
        if ($user && (string) $user->status_id === (string) StatusesModel::PENDING && app(Invitations::class)->acceptOnSignIn($user)) {
            return $user->refresh();
        }
        // a deactivated user is refused as a password sign-in would be; anyone else was never invited
        throw $user ? new SignInRefused('failed') : new SignInRefused('not_invited', LoginIdentifier::maskEmail($email));
    }

    private function method(string $key): SignInMethod
    {
        return app(SignInMethods::class)->find($key) ?? abort(404);
    }

    /** A path inside the web app, never another site. */
    private function safePath(mixed $path): ?string
    {
        return is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\') ? $path : null;
    }

    /** @param  array<string, string>  $fragment */
    private function web(string $path, ?string $redirect = null, array $fragment = []): string
    {
        return rtrim((string) config('app.frontend_url'), '/').$path
            .($redirect ? '?'.http_build_query(['redirect' => $redirect]) : '')
            .($fragment ? '#'.http_build_query($fragment, '', '&', PHP_QUERY_RFC3986) : '');
    }

    /** The phone app's deep link scheme, or null when it has none (or an unusable one). */
    private function phoneScheme(): ?string
    {
        $scheme = strtolower(trim((string) config('app.phone_sign_in_scheme')));

        return preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme) && ! in_array($scheme, ['http', 'https', 'javascript', 'data', 'file'], true) ? $scheme : null;
    }

    /** @param  array<string, string>  $params  in the query: a deep link keeps no fragment */
    private function phone(string $path, ?string $redirect = null, array $params = []): string
    {
        $query = array_filter(['redirect' => $redirect] + $params);

        return $this->phoneScheme().':/'.$path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
    }
}
