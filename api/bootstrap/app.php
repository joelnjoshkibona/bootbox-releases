<?php

use App\Http\Middleware\CheckUserActiveMiddleware;
use App\Http\Middleware\NoStoreApiMiddleware;
use App\Http\Middleware\SanitizeInputMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\LocationContextMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\OpenToApiKeysMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\PermissionMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\SlideTokenExpiryMiddleware;
use App\Modules\Kernel\Access\Auth\Middlewares\TwoStepRequiredMiddleware;
use App\Modules\Kernel\Organizations\Organizations\Middlewares\ResolveOrganizationMiddleware;
use App\Modules\Kernel\System\Logs\Jobs\SaveErrorLog;
use App\Modules\Kernel\System\Logs\Middlewares\RequestLoggingMiddleware;
use App\Modules\Kernel\System\ScheduledTasks\Services\AppScheduleDefinition;
use App\Platform\Support\Helpers;
use App\Platform\Support\RequestContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule) {
        // Extracted to AppScheduleDefinition so ScheduledTasksUpcomingService
        // can build the same list for display in a web request -- this
        // closure only ever runs when the CONSOLE kernel boots, never on an
        // HTTP request (see that class's docblock for why).
        AppScheduleDefinition::define($schedule);
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'location.context' => LocationContextMiddleware::class,
            'auth.active' => CheckUserActiveMiddleware::class,
            // a route a module opens to API keys
            'apikey' => OpenToApiKeysMiddleware::class,
        ]);

        // A guest is never redirected: this API has no 'login' route, and every /api error is JSON (401, see withExceptions).
        $middleware->redirectGuestsTo(fn () => null);

        // Locale detection — runs first so __() resolves correctly throughout the request
        $middleware->prepend(SetLocaleMiddleware::class);

        // Global input hardening — applied before controllers see any data
        $middleware->prepend(TrimStrings::class);
        $middleware->prepend(ConvertEmptyStringsToNull::class);
        $middleware->append(SanitizeInputMiddleware::class);

        // No Sanctum stateful/cookie SPA auth here on purpose: the web
        // app (axiosClient.ts) and the phone app are both pure bearer-token clients
        // that never call /sanctum/csrf-cookie or send credentials. Keeping
        // EnsureFrontendRequestsAreStateful prepended here forced every
        // request whose Origin matched SANCTUM_STATEFUL_DOMAINS (e.g. the
        // local Vite dev origin) onto the session+CSRF path instead, which
        // those clients never satisfy — including on POST /api/auth/login,
        // before any credential is even checked. Removing it leaves
        // auth:sanctum resolving bearer tokens exactly as before.
        $middleware->api(append: [
            NoStoreApiMiddleware::class,
            CheckUserActiveMiddleware::class,
            // (a feature puts its own middleware among these from its provider: App\Platform\Http\ApiMiddleware)
            // resolve the organization (X-Organization / {org}) and check the user is in it.
            ResolveOrganizationMiddleware::class,
            // an organization that requires two-step verification waits for a user's authenticator app
            TwoStepRequiredMiddleware::class,
            // "keep me signed in" tokens expire after 30 days without use.
            SlideTokenExpiryMiddleware::class,
        ]);

        // Request / error logging (must run last so it captures the full lifecycle)
        $middleware->append(RequestLoggingMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Every /api route answers in JSON, whatever the Accept header: a request without a sign-in (a browser following a
        // download link) gets 401, not a redirect to a 'login' route this API does not have (a 500).
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // An error is never kept by a client's cache either (the 503 of a server being updated, NoStoreApiMiddleware).
        $exceptions->respond(fn ($response, Throwable $e, Request $request) => $request->is('api/*') ? NoStoreApiMiddleware::mark($response) : $response);

        // A record that is not there, or not in the user's view (another location's), is a 404 that says so in words:
        // never "No query results for model [App\Modules\…]", which names a class and helps nobody.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*') || ! $e->getPrevious() instanceof ModelNotFoundException) {
                return null;
            }
            $result = Helpers::error(__('messages.not_found_here'), 404);

            return response()->json($result, 404);
        });

        // Map a raw `throw new \Exception($message, $httpCode)` to its
        // intended HTTP status. Every generated Service's own
        // `catch (ApplicationException $e)` branch already renders that
        // exception type correctly (422 + $e->getData()); anything that
        // escapes as a bare \Exception re-throws past every generated
        // catch block unchanged (see e.g. UsersDeleteService's
        // `catch (\Exception $e) { throw $e; }`) and previously always
        // rendered as a 500 regardless of the code it was constructed
        // with — nothing anywhere mapped getCode() to the real response
        // status. Scoped to the exact \Exception class (not a subclass)
        // so this never intercepts ValidationException, ModelNotFoundException,
        // ApplicationException, or any other exception type Laravel/the
        // app already renders correctly on its own.
        $exceptions->renderable(function (Exception $e) {
            if (get_class($e) !== Exception::class) {
                return null;
            }
            $code = $e->getCode();
            if ($code < 100 || $code > 599) {
                return null;
            }
            $result = Helpers::error($e->getMessage(), $code);

            return response()->json($result, $result['code']);
        });

        $exceptions->reportable(function (Throwable $e) {
            try {
                $request = request();
                $userId = null;
                try {
                    $userId = optional(auth('sanctum')->user())->id;
                } catch (Throwable $ignored) {
                }

                $previousChain = [];
                $prev = $e->getPrevious();
                $depth = 0;
                while ($prev && $depth < 3) {
                    $previousChain[] = get_class($prev).': '.$prev->getMessage()
                        .' at '.$prev->getFile().':'.$prev->getLine();
                    $prev = $prev->getPrevious();
                    $depth++;
                }

                // The same redaction as the request log: tokens, passwords, codes and cookies never reach the error log.
                $logs = app(RequestLoggingMiddleware::class);
                $headers = [];
                foreach ($request->headers->all() as $name => $values) {
                    $headers[$name] = is_array($values) && count($values) === 1 ? $values[0] : $values;
                }

                $body = $request->all();
                $query = $request->query->all();

                $truncate = static function ($value, int $max = 8192) {
                    $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    if ($json !== false && strlen($json) > $max) {
                        return ['_truncated' => true, '_size' => strlen($json), 'preview' => substr($json, 0, $max)];
                    }

                    return $value;
                };

                $dispatchKey = 'error_dispatch:'.sha1(get_class($e).':'.$e->getFile().':'.$e->getLine());
                if (! Cache::add($dispatchKey, 1, now()->addSeconds(30))) {
                    return false;
                }

                SaveErrorLog::dispatch([
                    // the app's own id only when it is a plain one: an error before the request log's middleware ran still has
                    // the header as the client sent it, and error_logs.request_id holds 255 characters and no null
                    'request_id' => RequestLoggingMiddleware::plainRequestId($request->header('X-Request-ID')) ?? (string) Str::uuid(),
                    'event_sequence' => RequestContext::nextSequence(),
                    'occurred_at' => RequestContext::getOccurredAt(),
                    'module' => 'System',
                    'action' => 'GlobalHandler',
                    'message' => $e->getMessage(),
                    'stack_trace' => $e->getTraceAsString(),
                    'context' => [ // an array: the model casts it to JSON (encoding it here as well stored it twice)
                        'exception_class' => get_class($e),
                        'user_id' => $userId,
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                        'code' => $e->getCode(),
                        'url' => $logs->loggedUrl($request),
                        'method' => $request->method(),
                        'ip' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'environment' => config('app.env'),
                        'previous_exceptions' => $previousChain,
                        'headers' => $logs->redact($headers),
                        'query' => $truncate($logs->redact($query)),
                        'body' => $truncate($logs->redact($body)),
                    ],
                ]);
            } catch (Throwable $loggingError) {
                Log::error('Failed to save error log: '.$loggingError->getMessage());
            }

        });
    })->create();
