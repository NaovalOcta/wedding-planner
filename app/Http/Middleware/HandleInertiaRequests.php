<?php

namespace App\Http\Middleware;

use App\Actions\Weddings\ResolveNavigationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);
        if ($request->routeIs('weddings.budgets.show') && ! $request->header('X-Inertia') && $request->wantsJson()) {
            $response->setVary('Accept', false);
        }

        return $response;
    }

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->routeIs('guest-invitations.show', 'guest-rsvp.*', 'guest-phone-challenges.*')) {
            return [...parent::share($request), 'name' => config('app.name')];
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'navigationContext' => Inertia::always(fn () => app(ResolveNavigationContext::class)->handle($request)),
            'auth' => [
                'user' => fn () => $request->user() ? [
                    ...Arr::except($request->user()->toArray(), ['profile_photo']),
                    'avatar' => $request->user()->profilePhotoUrl(),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
