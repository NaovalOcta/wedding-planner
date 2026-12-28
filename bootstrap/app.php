<?php

use App\Actions\Guests\ResolveRsvpSettingsReturn;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Http\Controllers\RunScheduledTasksController;
use App\Http\Controllers\WeddingResetController;
use App\Http\Middleware\EnforceAuthSessionVersion;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Guest;
use App\Models\Wedding;
use App\Support\WeddingResetTestingGate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Outside the web group: the caller is a scheduler with a bearer
            // token, not a browser with a session.
            Route::get('cron/run', RunScheduledTasksController::class)
                ->middleware('throttle:10,1')
                ->name('cron.run');

            // Testing-only seam for isolated acceptance testing. Never registered
            // outside APP_ENV=testing with the explicit WEDDING_RESET_TESTING_ONLY
            // flag; local, staging and production ignore the flag entirely.
            if (WeddingResetTestingGate::enabled()) {
                Route::middleware(['web', 'auth', 'verified'])
                    ->post('weddings/{wedding}/reset', [WeddingResetController::class, 'store'])
                    ->name('weddings.reset.store');
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login.owner'));
        $middleware->trimStrings(except: ['expected_cycle', fn (Request $request): bool => $request->is('weddings/*/reset')]);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            AuthenticateSession::class,
            EnforceAuthSessionVersion::class,
            EnsureAccountIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isGuestRequest = fn (Request $request): bool => $request->routeIs('guest-invitations.show', 'guest-rsvp.*', 'guest-phone-challenges.*', 'weddings.guest-invitation.*', 'weddings.rsvp-settings.*', 'weddings.guests.*');
        $exceptions->report(function (Throwable $exception) use ($isGuestRequest): ?bool {
            if ($isGuestRequest(request())) {
                Log::error('Guest RSVP operation failed.', ['exception' => $exception::class, 'route' => request()->route()?->getName()]);

                return false;
            }

            return null;
        });
        $exceptions->render(function (StaleWeddingCycle $exception, Request $request) use ($isGuestRequest): ?Symfony\Component\HttpFoundation\Response {
            if ($isGuestRequest($request)) {
                return null;
            }

            $wedding = $request->route('wedding');
            $fallback = match (true) {
                $request->routeIs('weddings.events.*') => 'weddings.events.index',
                $request->routeIs('weddings.budgets.*', 'weddings.budget-categories.*') => 'weddings.budgets.index',
                $request->routeIs('weddings.vendors.*') => 'weddings.vendors.index',
                $request->routeIs('weddings.checklists.*') => 'weddings.checklists.index',
                $request->routeIs('weddings.tasks.*') => 'weddings.tasks.index',
                $request->routeIs('weddings.appointments.*', 'weddings.recurrence-groups.*') => 'weddings.appointments.index',
                default => null,
            };
            $dashboardWriter = $request->routeIs('weddings.invitations.*', 'weddings.membership.destroy', 'wedding-invitations.redeem');
            $formWriter = $request->routeIs('weddings.update', 'weddings.onboarding.complete', 'weddings.reset.store');

            if ($request->header('X-Inertia') === 'true' && $request->hasSession()
                && ($dashboardWriter || ($fallback !== null && $wedding instanceof Wedding)
                    || ($formWriter && $wedding instanceof Wedding))) {
                $target = $dashboardWriter
                    ? route('dashboard')
                    : ($formWriter ? route('weddings.show', $wedding) : route($fallback, $wedding));
                if ($wedding instanceof Wedding && $request->routeIs('weddings.update')
                    && ($request->query()['settings_context'] ?? null) === 'wedding-information') {
                    $target = app(ResolveNavigationContext::class)->informationReturnFrom($request, $wedding) ?? route('dashboard');
                } elseif ($wedding instanceof Wedding && ! $dashboardWriter) {
                    $root = route('weddings.show', $wedding);
                    $previous = $request->headers->get('referer', '');
                    $allowedPath = '~\A'.preg_quote($root, '~')
                        .'/(?:(?:budgets|vendors|checklists|tasks|appointments)(?:/[1-9][0-9]*)?|recurrence-groups/[1-9][0-9]*|information|onboarding)\z~';
                    $previousPath = explode('?', $previous, 2)[0];
                    if (preg_match($allowedPath, $previousPath) && ! str_contains($previous, '#')) {
                        $target = $previous;
                    }
                }

                $message = 'The planning cycle has changed. Reload before trying again.';
                Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

                return redirect()->to($target, 303)->withErrors(['expected_cycle' => $message]);
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'The planning cycle has changed.'], 409, $exception->getHeaders());
            }

            return null;
        });
        $exceptions->render(function (Throwable $exception, Request $request) use ($isGuestRequest): ?Symfony\Component\HttpFoundation\Response {
            if (! $isGuestRequest($request) || $exception instanceof AuthenticationException) {
                return null;
            }
            $guestErrorTarget = function () use ($request): ?string {
                $wedding = $request->route('wedding');
                $guest = $request->route('guest');
                if ($request->routeIs('weddings.rsvp-settings.update')) {
                    return $wedding instanceof Wedding
                        ? app(ResolveRsvpSettingsReturn::class)->handle($request, $wedding)
                        : null;
                }

                if ($guest instanceof Guest && ! $request->query->has('return_to')) {
                    return route('weddings.guests.show', [$wedding, $guest]);
                }

                return route('weddings.guests.index', $wedding);
            };
            if ($exception instanceof StaleWeddingCycle && $request->routeIs('weddings.guests.*', 'weddings.rsvp-settings.*') && $request->header('X-Inertia')) {
                $target = $guestErrorTarget();

                return $target === null
                    ? response()->json(['message' => 'This action is unauthorized.'], 403)
                    : redirect()->to($target)->withErrors(['expected_cycle' => 'The planning cycle has changed. Reload before trying again.']);
            }
            if ($exception instanceof ValidationException) {
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['message' => 'The submitted data is invalid.', 'errors' => $exception->errors()], 422);
                }

                if ($request->routeIs('weddings.guests.*', 'weddings.rsvp-settings.*')) {
                    $target = $guestErrorTarget();

                    return $target === null
                        ? response()->json(['message' => 'This action is unauthorized.'], 403)
                        : redirect()->to($target)->withErrors($exception->errors(), $exception->errorBag);
                }

                return redirect()->to($request->routeIs('weddings.*') ? route('weddings.show', $request->route('wedding')) : route('guest-rsvp.show'))->withErrors($exception->errors());
            }
            $status = match (true) {
                $exception instanceof AuthorizationException => 403,
                $exception instanceof ModelNotFoundException => 404,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 503,
            };

            return response()->json(['message' => match ($status) {
                403 => 'This action is unauthorized.', 404 => 'The requested resource is unavailable.',
                409 => 'The operation changed. Reload before trying again.', 429 => 'Phone verification is rate limited. Try again later.',
                419 => 'The session expired. Reload before trying again.', default => 'The Guest request could not be completed.',
            }], $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
        });
        $exceptions->respond(function (Symfony\Component\HttpFoundation\Response $response, Throwable $exception, Request $request) use ($isGuestRequest): Symfony\Component\HttpFoundation\Response {
            if ($isGuestRequest($request)) {
                $response->headers->set('Cache-Control', 'no-store, private');
                $response->headers->set('Referrer-Policy', 'no-referrer');
            }

            return $response;
        });
        $exceptions->render(function (LockTimeoutException $exception, Request $request): ?Response {
            if ($request->routeIs('auth.google.*', 'security.google.*', 'user-password.google-confirmation', 'user-password.store')) {
                return response('Permintaan belum dapat diproses. Silakan coba kembali.', 503)
                    ->header('Retry-After', '10');
            }

            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
