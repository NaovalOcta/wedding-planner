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

        $hints = $this->hints($request);
        if ($hints === null) {
            return $this->account('invalid');
        }
        if ($hints === [] || $hints['nav_origin'] === 'account') {
            return $this->account('none');
        }
        if ($hints['nav_origin'] === 'invited-projects') {
            return $this->invited();
        }

        $id = $hints['nav_wedding'];
        $wedding = Wedding::query()->find($id);
        if ($wedding === null || ! $this->hasExactModelKey($wedding)
            || ! Gate::forUser($request->user())->allows('view', $wedding)) {
            return $this->account('unavailable');
        }
        $membership = $this->resolveWeddingMembership->handle($request->user(), $wedding);
        if ($membership?->role === 'owner') {
            if ($wedding->onboarding_status === 'incomplete') {
                return $this->account('onboarding-required', false);
            }
            if ($wedding->onboarding_status !== 'completed') {
                return $this->account('integrity-review', false);
            }
        }

        return $this->readyWedding($request->user(), $wedding);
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
            'informationTarget' => route('weddings.information.show', $id, false),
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
