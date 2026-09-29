<?php

namespace App\Actions\Auth;

use App\Actions\Weddings\ResolveOwnedWedding;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Enums\AccountStatus;
use App\Enums\AuthenticationEntry;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DetermineAuthenticatedDestination
{
    public function __construct(
        private AuthenticationEntryContext $context,
        private ResolveOwnedWedding $resolveOwnedWedding,
        private ResolveWeddingMembership $resolveWeddingMembership,
    ) {}

    /**
     * Determine the route for an authenticated account state.
     */
    public function for(User $user, Request $request): string
    {
        if ($user->account_status === AccountStatus::Deactivated) {
            return route('account.reactivate.show');
        }

        if (! $user->hasVerifiedEmail()) {
            return route('verification.notice');
        }

        if ($this->context->peek($request, $user) === AuthenticationEntry::Owner) {
            $this->context->consume($request, $user);

            return $this->ownerDestination($this->resolveOwnedWedding->handle($user));
        }

        return route('dashboard');
    }

    /**
     * @param  array{state: 'none'|'active'|'trashed'|'multiple', wedding: Wedding|null}  $owned
     */
    public function ownerDestination(array $owned): string
    {
        if ($owned['state'] === 'none') {
            return route('weddings.onboarding.create');
        }

        abort_unless($owned['state'] === 'active', 409, 'Owned Wedding requires integrity review or recovery.');

        if ($owned['wedding']->onboarding_status === 'incomplete') {
            return route('weddings.onboarding.edit', $owned['wedding']);
        }

        abort_unless($owned['wedding']->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');

        return route('weddings.show', $owned['wedding']);
    }

    public function acceptsIntended(User $user, Request $request, mixed $intended): bool
    {
        if ($request->user()?->id !== $user->id
            || $user->account_status !== AccountStatus::Active
            || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if (! is_string($intended) || preg_match('/[\x00-\x20\\\\]/', $intended)) {
            return false;
        }

        $parts = parse_url($intended);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])
            || str_starts_with($intended, '//')
            || (isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true))
            || (isset($parts['host']) && ($parts['host'] !== $request->getHost()
                || ($parts['scheme'] ?? null) !== $request->getScheme()
                || ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)) !== $request->getPort()))
            || (! isset($parts['host']) && ! str_starts_with($intended, '/'))) {
            return false;
        }

        $candidate = Request::create(isset($parts['host']) ? $intended : $request->getSchemeAndHttpHost().$intended, 'GET');
        $routes = new RouteCollection;
        foreach (Route::getRoutes() as $route) {
            $routes->add(clone $route);
        }

        try {
            $route = $routes->match($candidate);
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return false;
        }

        $entry = $this->context->peek($request, $user);
        $name = $route->getName();

        if (in_array($name, ['home', 'profile.edit', 'appearance.edit'], true)) {
            return true;
        }

        if ($name === 'dashboard') {
            return $entry !== AuthenticationEntry::Owner;
        }

        if ($name === 'invited-projects.index') {
            return $entry !== AuthenticationEntry::Owner;
        }

        if ($name === 'weddings.onboarding.create') {
            return $entry !== AuthenticationEntry::Member && $this->resolveOwnedWedding->handle($user)['state'] === 'none';
        }

        if (! in_array($name, ['weddings.show', 'weddings.onboarding.edit', 'invited-projects.show'], true)) {
            return false;
        }

        $wedding = (new Wedding)->resolveRouteBinding($route->parameter('wedding'), $route->bindingFieldFor('wedding'));
        if ($wedding === null) {
            return false;
        }

        if ($name === 'invited-projects.show') {
            return $entry !== AuthenticationEntry::Owner
                && $this->resolveWeddingMembership->handle($user, $wedding)?->role === 'member'
                && $user->can('view', $wedding);
        }

        if ($name === 'weddings.onboarding.edit') {
            return $entry !== AuthenticationEntry::Member
                && $user->can('update', $wedding)
                && $wedding->onboarding_status === 'incomplete';
        }

        return $user->can('view', $wedding)
            && (! $user->weddingMemberships()->where('wedding_id', $wedding->id)->where('role', 'owner')->exists()
                || $wedding->onboarding_status === 'completed');
    }
}
