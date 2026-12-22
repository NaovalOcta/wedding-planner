<?php

namespace App\Actions\Weddings;

use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ResolveNavigationContext
{
    public function __construct(private ResolveWeddingMembership $resolveWeddingMembership) {}

    /**
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}|null
     */
    public function handle(Request $request): ?array
    {
        if ($request->user() === null || ! $request->isMethod('GET')) {
            return null;
        }

        $seed = $request->attributes->get(self::class);
        if ($seed instanceof Wedding) {
            if (! $this->hasExactModelKey($seed)) {
                return $this->account('unavailable');
            }

            return $this->readyWedding($request->user(), $seed);
        }
        if ($seed === 'invited-projects') {
            return $this->invited();
        }
        if (! $request->routeIs('profile.edit', 'security.edit', 'appearance.edit')) {
            return null;
        }

        return $this->profileContextFromHints($request);
    }

    /**
     * Return only an authorized finite navigation query for an existing Profile mutation.
     *
     * @return array{nav_origin?: string, nav_wedding?: string}
     */
    public function profileReturnQuery(Request $request): array
    {
        if (! $request->routeIs('profile.update', 'profile-photo.update', 'profile-photo.destroy')) {
            return [];
        }

        return $this->canonicalReturnQuery($this->profileContextFromHints($request));
    }

    /**
     * Return only an authorized finite navigation query for an allowlisted
     * Security mutation that keeps the user on Security.
     *
     * @return array{nav_origin?: string, nav_wedding?: string}
     */
    public function securityReturnQuery(Request $request): array
    {
        if (! $request->routeIs('security.google.link', 'security.google.unlink')) {
            return [];
        }

        return $this->canonicalReturnQuery($this->profileContextFromHints($request));
    }

    /**
     * Re-authorize a canonical return query retained by a server-side operation.
     *
     * The saved value is treated as untrusted input and passes the same strict
     * shape, key-bound and Wedding authorization checks as a raw hint.
     *
     * @return array{nav_origin?: string, nav_wedding?: string}
     */
    public function revalidateReturnQuery(?User $user, mixed $saved): array
    {
        if ($user === null || ! is_array($saved)) {
            return [];
        }

        if (array_diff(array_keys($saved), ['nav_origin', 'nav_wedding']) !== []) {
            return [];
        }

        $hints = [];
        foreach (['nav_origin', 'nav_wedding'] as $key) {
            if (! array_key_exists($key, $saved)) {
                continue;
            }
            if (! is_string($saved[$key])) {
                return [];
            }
            $hints[$key] = $saved[$key];
        }

        $origin = $hints['nav_origin'] ?? null;
        if (! in_array($origin, ['invited-projects', 'wedding-dashboard'], true)) {
            return [];
        }
        if ($origin === 'invited-projects') {
            return array_key_exists('nav_wedding', $hints)
                ? []
                : $this->canonicalReturnQuery($this->invited());
        }

        $id = $hints['nav_wedding'] ?? '';
        if (! preg_match('/\A[1-9][0-9]*\z/', $id) || strlen($id) > 20
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            return [];
        }

        return $this->canonicalReturnQuery($this->contextFromHints([
            'nav_origin' => 'wedding-dashboard',
            'nav_wedding' => $id,
        ], $user));
    }

    /**
     * Resolve untrusted query hints into a server-authorized Settings context.
     *
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}
     */
    private function profileContextFromHints(Request $request): array
    {
        $hints = $this->hints($request);

        return $hints === null
            ? $this->account('invalid')
            : $this->contextFromHints($hints, $request->user());
    }

    /**
     * Authorize already strictly parsed hints for the current actor.
     *
     * @param  array{nav_origin?: string, nav_wedding?: string}  $hints
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}
     */
    private function contextFromHints(array $hints, User $actor): array
    {
        $origin = $hints['nav_origin'] ?? 'account';
        if ($origin === 'account') {
            return $this->account('none');
        }
        if ($origin === 'invited-projects') {
            return $this->invited();
        }

        $id = $hints['nav_wedding'] ?? null;
        if (! is_string($id)) {
            return $this->account('unavailable');
        }
        $wedding = Wedding::query()->find($id);
        if ($wedding === null || ! $this->hasExactModelKey($wedding)
            || ! Gate::forUser($actor)->allows('view', $wedding)) {
            return $this->account('unavailable');
        }
        $membership = $this->resolveWeddingMembership->handle($actor, $wedding);
        if ($membership?->role === 'owner') {
            if ($wedding->onboarding_status === 'incomplete') {
                return $this->account('onboarding-required', false);
            }
            if ($wedding->onboarding_status !== 'completed') {
                return $this->account('integrity-review', false);
            }
        }

        return $this->readyWedding($actor, $wedding);
    }

    /**
     * Reduce an authorized context to the finite query accepted by Security.
     *
     * @param  array{state: string, origin: string, weddingId: ?string}  $context
     * @return array{nav_origin?: string, nav_wedding?: string}
     */
    private function canonicalReturnQuery(array $context): array
    {
        if ($context['state'] !== 'ready') {
            return [];
        }
        if ($context['origin'] === 'wedding-dashboard' && $context['weddingId'] !== null) {
            return ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => $context['weddingId']];
        }
        if ($context['origin'] === 'invited-projects') {
            return ['nav_origin' => 'invited-projects'];
        }

        return [];
    }

    /**
     * Existing integer model casts cannot authorize the upper unsigned key range safely.
     */
    private function hasExactModelKey(Wedding $wedding): bool
    {
        $id = (string) $wedding->getRawOriginal('id');
        $maximum = (string) PHP_INT_MAX;
        if (strlen($id) > strlen($maximum)
            || (strlen($id) === strlen($maximum) && strcmp($id, $maximum) > 0)) {
            return false;
        }

        return (string) $wedding->getKey() === $id;
    }

    public function informationReturnFrom(Request $request, Wedding $wedding): ?string
    {
        if (($request->query()['settings_context'] ?? null) !== 'wedding-information'
            || ! $request->user() instanceof User) {
            return null;
        }

        $current = Wedding::query()->find($wedding->getRawOriginal('id'));

        return $current === null ? null : $this->informationTarget($request->user(), $current, absolute: true);
    }

    private function informationTarget(User $actor, Wedding $wedding, bool $absolute = false): ?string
    {
        if ($wedding->onboarding_status !== 'completed' || ! $this->hasExactModelKey($wedding)
            || ! Gate::forUser($actor)->allows('view', $wedding)) {
            return null;
        }

        return route('weddings.information.show', (string) $wedding->getRawOriginal('id'), $absolute);
    }

    /**
     * Inspect raw keys before PHP can collapse duplicates or normalize bracket/dot forms.
     *
     * @return array{nav_origin?: string, nav_wedding?: string}|null
     */
    private function hints(Request $request): ?array
    {
        $hints = [];
        foreach (explode('&', (string) $request->server->get('QUERY_STRING', '')) as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/%(?![0-9a-fA-F]{2})/', $part)) {
                return null;
            }
            [$rawKey, $rawValue] = array_pad(explode('=', $part, 2), 2, '');
            $key = urldecode($rawKey);
            $normalized = str_replace(['.', ' '], '_', $key);
            if (! str_starts_with($normalized, 'nav_') && ! str_starts_with($normalized, 'nav%')) {
                continue;
            }
            if (! in_array($key, ['nav_origin', 'nav_wedding'], true) || array_key_exists($key, $hints)) {
                return null;
            }
            $hints[$key] = urldecode($rawValue);
        }
        if ($hints === []) {
            return [];
        }
        $origin = $hints['nav_origin'] ?? null;
        if (! in_array($origin, ['account', 'invited-projects', 'wedding-dashboard'], true)) {
            return null;
        }
        if ($origin !== 'wedding-dashboard') {
            return array_key_exists('nav_wedding', $hints) ? null : $hints;
        }
        $id = $hints['nav_wedding'] ?? '';
        if (! preg_match('/\A[1-9][0-9]*\z/', $id) || strlen($id) > 20
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            return null;
        }

        return $hints;
    }

    /**
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}
     */
    private function account(string $state, bool $fallback = true): array
    {
        return [
            'state' => $state, 'origin' => 'account', 'weddingId' => null,
            'dashboardTarget' => null, 'returnTarget' => null, 'checklistTarget' => null,
            'fallbackTarget' => $fallback ? route('dashboard', absolute: false) : null,
            'guestsTarget' => null, 'rsvpsTarget' => null, 'rsvpSettingsTarget' => null, 'informationTarget' => null,
            'planningCycleVersion' => null, 'eventsTarget' => null,
        ];
    }

    /**
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}
     */
    private function readyWedding(User $actor, Wedding $wedding): array
    {
        $id = (string) $wedding->getRawOriginal('id');
        $target = route('weddings.show', $id, false);

        return [
            'state' => 'ready', 'origin' => 'wedding-dashboard', 'weddingId' => $id,
            'dashboardTarget' => $target, 'returnTarget' => $target, 'fallbackTarget' => null,
            'checklistTarget' => route('weddings.checklists.index', $id, false),
            'guestsTarget' => route('weddings.guests.index', $id, false),
            'rsvpsTarget' => route('weddings.rsvps.index', $id, false),
            'rsvpSettingsTarget' => route('weddings.rsvp-settings.show', $id, false),
            'informationTarget' => $this->informationTarget($actor, $wedding),
            'planningCycleVersion' => (string) $wedding->planning_cycle_version,
            'eventsTarget' => $this->eventsTarget($actor, $wedding, $id),
        ];
    }

    /**
     * Grant the Event capability only when the actor is eligible at the
     * account level and the current Event policy allows listing. Existing
     * targets and semantics are unchanged; the server stays authoritative.
     */
    private function eventsTarget(User $actor, Wedding $wedding, string $id): ?string
    {
        if (! $actor->isEligibleForWeddingInvitation()) {
            return null;
        }
        if (! Gate::forUser($actor)->allows('viewAny', [Event::class, $wedding])) {
            return null;
        }

        return route('weddings.events.index', $id, false);
    }

    /**
     * @return array{state: string, origin: string, weddingId: ?string, dashboardTarget: ?string, returnTarget: ?string, fallbackTarget: ?string, checklistTarget: ?string, guestsTarget: ?string, rsvpsTarget: ?string, rsvpSettingsTarget: ?string, informationTarget: ?string, planningCycleVersion: ?string, eventsTarget: ?string}
     */
    private function invited(): array
    {
        $target = route('invited-projects.index', absolute: false);

        return [
            'state' => 'ready', 'origin' => 'invited-projects', 'weddingId' => null,
            'dashboardTarget' => null, 'returnTarget' => $target, 'fallbackTarget' => $target, 'checklistTarget' => null,
            'guestsTarget' => null, 'rsvpsTarget' => null, 'rsvpSettingsTarget' => null, 'informationTarget' => null,
            'planningCycleVersion' => null, 'eventsTarget' => null,
        ];
    }
}
