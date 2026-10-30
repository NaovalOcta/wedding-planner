<?php

namespace App\Http\Middleware;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Models\Wedding;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function handle(Request $request, Closure $next)
    {
        $response = parent::handle($request, $next);

        if (! $request->isMethod('GET') && $request->is('settings/*') && $response instanceof RedirectResponse && $request->user()) {
            $target = $response->getTargetUrl();
            $settingsTargets = [route('profile.edit'), route('security.edit')];
            $referer = (string) $request->headers->get('referer');
            $parts = parse_url($referer);
            $origin = is_array($parts) && isset($parts['scheme'], $parts['host'])
                ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
                : null;
            parse_str(is_array($parts) ? ($parts['query'] ?? '') : '', $query);
            $id = $query['navigation_wedding'] ?? null;
            if (in_array($target, $settingsTargets, true) && $origin === $request->getSchemeAndHttpHost()
                && in_array($parts['path'] ?? '', ['/settings/profile', '/settings/security'], true)
                && is_string($id) && ctype_digit($id) && (int) $id > 0) {
                $wedding = Wedding::query()->find((int) $id);
                if ($wedding !== null && Gate::forUser($request->user())->allows('view', $wedding)) {
                    $response->setTargetUrl($target.'?navigation_wedding='.$wedding->id);
                }
            }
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
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'navigationWedding' => fn (): ?array => $this->navigationWedding($request),
            'auth' => [
                'navigationEntry' => fn () => $request->user()
                    ? app(AuthenticationEntryContext::class)->effectiveEntry($request, $request->user())?->value
                    : null,
                'user' => fn () => $request->user() ? [
                    ...Arr::except($request->user()->toArray(), ['profile_photo']),
                    'avatar' => $request->user()->profilePhotoUrl(),
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{id: int, wedding_name: string}|null */
    private function navigationWedding(Request $request): ?array
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        $current = $request->route('wedding');
        $prefetch = str_contains(strtolower((string) $request->header('Purpose')), 'prefetch')
            || str_contains(strtolower((string) $request->header('Sec-Purpose')), 'prefetch')
            || str_contains(strtolower((string) $request->header('X-Purpose')), 'prefetch');
        if ($current instanceof Wedding && ($request->attributes->get('navigation_authorized_wedding_id') === $current->id || Gate::forUser($user)->allows('view', $current))) {
            if ($request->isMethod('GET') && ! $prefetch) {
                $request->session()->put('navigation.wedding', ['user_id' => $user->id, 'wedding_id' => $current->id]);
            }

            return ['id' => $current->id, 'wedding_name' => $current->wedding_name];
        }

        if ($request->is('settings/*')) {
            $id = $request->query('navigation_wedding');
            $wedding = is_string($id) && ctype_digit($id) && (int) $id > 0
                ? Wedding::query()->find((int) $id)
                : null;

            return $wedding !== null && Gate::forUser($user)->allows('view', $wedding)
                ? ['id' => $wedding->id, 'wedding_name' => $wedding->wedding_name]
                : null;
        }

        $context = $request->session()->get('navigation.wedding');
        $wedding = is_array($context) && ($context['user_id'] ?? null) === $user->id && is_int($context['wedding_id'] ?? null)
            ? Wedding::query()->find($context['wedding_id'])
            : null;
        if ($wedding === null || ! Gate::forUser($user)->allows('view', $wedding)) {
            if (! $prefetch) {
                $request->session()->forget('navigation.wedding');
            }

            return null;
        }

        return ['id' => $wedding->id, 'wedding_name' => $wedding->wedding_name];
    }
}
