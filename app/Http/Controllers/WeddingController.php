<?php

namespace App\Http\Controllers;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Weddings\BuildWeddingDashboardData;
use App\Actions\Weddings\CompleteWeddingOnboarding;
use App\Actions\Weddings\CreateWedding;
use App\Actions\Weddings\ListAccessibleWeddings;
use App\Actions\Weddings\ListInvitedWeddings;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\Weddings\ResolveOwnedWedding;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Actions\Weddings\UpdateWedding;
use App\Enums\AuthenticationEntry;
use App\Http\Requests\Weddings\CompleteWeddingOnboardingRequest;
use App\Http\Requests\Weddings\StoreWeddingRequest;
use App\Http\Requests\Weddings\UpdateWeddingRequest;
use App\Models\User;
use App\Models\Wedding;
use App\Support\WeddingResetTestingGate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class WeddingController extends Controller
{
    /**
     * Render the dashboard with every Wedding accessible through an active contextual membership.
     */
    public function dashboard(Request $request, ListAccessibleWeddings $listAccessibleWeddings, AuthenticationEntryContext $context, ResolveOwnedWedding $resolveOwnedWedding, DetermineAuthenticatedDestination $destination): Response|RedirectResponse
    {
        $entry = $context->peek($request, $request->user());

        if ($entry === AuthenticationEntry::Owner) {
            return redirect()->to($destination->ownerDestination($resolveOwnedWedding->handle($request->user())));
        }

        if ($entry === AuthenticationEntry::Member) {
            return to_route('invited-projects.index');
        }

        return Inertia::render('dashboard', [
            'accessibleWeddings' => $listAccessibleWeddings->handle($request->user()),
        ]);
    }

    public function create(Request $request, ResolveOwnedWedding $resolveOwnedWedding, DetermineAuthenticatedDestination $destination, AuthenticationEntryContext $context): Response|RedirectResponse
    {
        $owned = $resolveOwnedWedding->handle($request->user());

        if ($owned['state'] !== 'none') {
            return redirect()->to($destination->ownerDestination($owned));
        }

        if ($context->peek($request, $request->user()) === AuthenticationEntry::Owner) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('weddings/onboarding', [
            'weddingId' => null,
            'onboardingTarget' => null,
            'onboardingInput' => [],
            'expectedCycle' => null,
        ]);
    }

    /**
     * Store a new wedding and its creator-owner membership.
     */
    public function store(StoreWeddingRequest $request, CreateWedding $createWedding, ManageGuestInvitation $guestInvitation): RedirectResponse
    {
        $wedding = $createWedding->handle($request->user(), $request->weddingData());
        $this->provisionInvitation($request->user(), $wedding, $guestInvitation);

        return to_route('weddings.show', $wedding);
    }

    /**
     * Update the specified wedding and synchronize its lifecycle status.
     */
    public function update(UpdateWeddingRequest $request, Wedding $wedding, UpdateWedding $updateWedding, ResolveNavigationContext $context): RedirectResponse
    {
        $updated = $updateWedding->handle($request->user(), $wedding, $request->weddingData());

        if (($request->query()['settings_context'] ?? null) === 'wedding-information') {
            return redirect()->to($context->informationReturnFrom($request, $updated) ?? route('dashboard'));
        }

        return to_route('weddings.show', $wedding);
    }

    /**
     * Present the Wedding Information view. Owners may edit Information that
     * normal updates own; Members receive the same page read-only. The
     * cycle estimate is initialized during onboarding and cannot be changed
     * here. The Wedding Reset control stays closed until the approved
     * activation gate turns it on.
     */
    public function information(Request $request, Wedding $wedding, ResolveWeddingMembership $resolveWeddingMembership): Response|RedirectResponse
    {
        Gate::authorize('view', $wedding);

        $membership = $resolveWeddingMembership->handle($request->user(), $wedding);
        abort_unless($membership !== null, 403);
        if ($membership->role === 'owner' && $wedding->onboarding_status === 'incomplete') {
            return to_route('weddings.onboarding.edit', $wedding);
        }
        if ($membership->role !== 'owner' && $wedding->onboarding_status !== 'completed') {
            abort(403);
        }

        $request->attributes->set(ResolveNavigationContext::class, $wedding);

        $owner = $membership->role === 'owner';
        $canEdit = $owner && $wedding->onboarding_status === 'completed' && $wedding->status !== 'Cancelled';
        $resetTestingTarget = WeddingResetTestingGate::target($wedding, $membership->role);

        return Inertia::render('weddings/information', [
            'wedding' => [
                'id' => (string) $wedding->getRawOriginal('id'),
                'wedding_name' => $wedding->wedding_name,
                'bride_name' => $wedding->bride_name,
                'groom_name' => $wedding->groom_name,
                'wedding_date' => $wedding->wedding_date?->format('Y-m-d'),
                'wedding_end_date' => $wedding->wedding_end_date?->format('Y-m-d'),
                'description' => $wedding->description,
                'venue' => $wedding->venue,
                'address' => $wedding->address,
                'city' => $wedding->city,
                'initial_guest_count' => $wedding->initial_guest_count,
            ],
            'permissions' => ['update' => $canEdit],
            // The Wedding Reset control stays closed outside the approved activation
            // gate. The testing-only seam exists solely for isolated acceptance
            // testing, is fail-closed everywhere else (see WeddingResetTestingGate),
            // and only ever grants the capability to an eligible current Owner.
            'canReset' => $resetTestingTarget !== null,
            'resetTarget' => $resetTestingTarget,
        ]);
    }

    /**
     * Render the existing Wedding Project entry component for an authorized member.
     */
    public function show(Request $request, Wedding $wedding, AuthenticationEntryContext $context, ManageGuestInvitation $guestInvitation, BuildWeddingDashboardData $dashboard, ResolveNavigationContext $navigation): HttpResponse
    {
        abort_unless(BuildWeddingDashboardData::hasExactKey($wedding), 404);

        $role = $request->user()->weddingMemberships()->where('wedding_id', $wedding->id)->value('role');
        $actor = $request->user();
        $snapshot = [(string) $wedding->getRawOriginal('id'), (string) $wedding->planning_cycle_version, $wedding->status, $wedding->onboarding_status, $role, $actor->getRawOriginal('account_status'), $actor->getRawOriginal('email_verified_at')];
        $invitation = null;
        $projection = $dashboard->handle($actor, $wedding, CarbonImmutable::now('Asia/Jakarta')->startOfSecond());

        $currentActor = User::query()->findOrFail($actor->getKey());
        if (! $currentActor->hasVerifiedEmail()) {
            return to_route('verification.notice');
        }
        if (! $currentActor->isEligibleForWeddingInvitation()) {
            return to_route('account.reactivate.show');
        }
        $current = Wedding::query()->findOrFail($wedding->getRawOriginal('id'));
        $currentRole = $currentActor->weddingMemberships()->where('wedding_id', $current->getRawOriginal('id'))->value('role');
        if ($request->routeIs('invited-projects.show')) {
            abort_unless($currentRole === 'member', 403);
        }
        if ($currentRole === 'owner') {
            if ($current->onboarding_status === 'incomplete') {
                return to_route('weddings.onboarding.edit', $current);
            }
            abort_unless($current->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');
        }
        $freshSnapshot = [(string) $current->getRawOriginal('id'), (string) $current->planning_cycle_version, $current->status, $current->onboarding_status, $currentRole, $currentActor->getRawOriginal('account_status'), $currentActor->getRawOriginal('email_verified_at')];
        // The current source policies depend on the root, membership role and account eligibility captured here.
        if ($snapshot !== $freshSnapshot) {
            $projection = BuildWeddingDashboardData::unavailable();
            if ($currentRole === 'owner') {
                $currentCapabilities = $dashboard->capabilities($currentActor, $current);
                $verifiedActor = User::query()->findOrFail($currentActor->getKey());
                $verifiedWedding = Wedding::query()->findOrFail($current->getRawOriginal('id'));
                $verifiedRole = $verifiedActor->weddingMemberships()->where('wedding_id', $verifiedWedding->getRawOriginal('id'))->value('role');
                $verifiedSnapshot = [(string) $verifiedWedding->getRawOriginal('id'), (string) $verifiedWedding->planning_cycle_version, $verifiedWedding->status, $verifiedWedding->onboarding_status, $verifiedRole, $verifiedActor->getRawOriginal('account_status'), $verifiedActor->getRawOriginal('email_verified_at')];
                abort_unless($verifiedSnapshot === $freshSnapshot && $verifiedActor->isEligibleForWeddingInvitation()
                    && Gate::forUser($verifiedActor)->allows('view', $verifiedWedding)
                    && $dashboard->capabilities($verifiedActor, $verifiedWedding) === $currentCapabilities, 403);
                $currentActor = $verifiedActor;
                $current = $verifiedWedding;
            } else {
                Gate::forUser($currentActor)->authorize('view', $current);
            }
        }
        if ($currentRole !== null && $context->peek($request, $currentActor)?->value === $currentRole) {
            $context->consume($request, $currentActor);
        }
        $invitation = $currentRole === 'owner' ? $guestInvitation->metadata($currentActor, $current) : null;
        $request->setUserResolver(fn () => $currentActor);
        $request->attributes->set(ResolveNavigationContext::class, $current);

        $props = [
            'dashboard' => Inertia::always($projection),
            'navigationContext' => Inertia::always($navigation->handle($request)),
            'auth' => Inertia::always(['user' => [...Arr::except($currentActor->toArray(), ['profile_photo']), 'avatar' => $currentActor->profilePhotoUrl()]]),
        ];
        if ($currentRole === 'owner' || $request->header('X-Inertia-Partial-Component') === 'project/dashboard') {
            $props['guestInvitation'] = Inertia::always($invitation);
        }
        $response = Inertia::render('project/dashboard', $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function editOnboarding(Request $request, Wedding $wedding, AuthenticationEntryContext $context): Response
    {
        Gate::authorize('update', $wedding);
        abort_unless($wedding->onboarding_status === 'incomplete', 409, 'This Wedding does not require onboarding.');

        if ($context->peek($request, $request->user()) === AuthenticationEntry::Owner) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('weddings/onboarding', [
            'weddingId' => (string) $wedding->getRawOriginal('id'),
            'onboardingTarget' => route('weddings.onboarding.complete', (string) $wedding->getRawOriginal('id'), false),
            'onboardingInput' => [
                'wedding_name' => $wedding->wedding_name,
                'bride_name' => $wedding->bride_name,
                'groom_name' => $wedding->groom_name,
                'wedding_date' => $wedding->wedding_date?->format('Y-m-d'),
                'wedding_end_date' => $wedding->wedding_end_date?->format('Y-m-d'),
                'description' => $wedding->description,
                'initial_guest_count' => $wedding->initial_guest_count,
                'venue' => $wedding->venue,
                'address' => $wedding->address,
                'city' => $wedding->city,
            ],
            'expectedCycle' => (string) $wedding->planning_cycle_version,
        ]);
    }

    public function completeOnboarding(CompleteWeddingOnboardingRequest $request, Wedding $wedding, CompleteWeddingOnboarding $completeWeddingOnboarding, ManageGuestInvitation $guestInvitation): RedirectResponse
    {
        $completed = $completeWeddingOnboarding->handle($request->user(), $wedding, $request->weddingData());
        $this->provisionInvitation($request->user(), $completed, $guestInvitation);

        return to_route('weddings.show', $wedding);
    }

    /**
     * Reject legacy Wedding cancellation.
     */
    public function cancel(Wedding $wedding): never
    {
        Gate::authorize('cancel', $wedding);
        abort(410, 'Wedding cancellation is no longer available.');
    }

    /**
     * Reject legacy Wedding restoration.
     */
    public function restore(Wedding $wedding): never
    {
        Gate::authorize('restore', $wedding);
        abort(410, 'Wedding restoration is no longer available.');
    }

    /**
     * Reject legacy Wedding deletion.
     */
    public function destroy(Wedding $wedding): never
    {
        Gate::authorize('delete', $wedding);
        abort(410, 'Wedding deletion is no longer available.');
    }

    /**
     * First-cycle invitation provisioning. Never rolls back an otherwise valid
     * Wedding; failures leave a recoverable path via the ordinary
     * generate/regenerate operations. Logs are sanitized (no credentials).
     */
    private function provisionInvitation(User $user, Wedding $wedding, ManageGuestInvitation $guestInvitation): void
    {
        try {
            $guestInvitation->provision($user, $wedding);
        } catch (Throwable $exception) {
            Log::warning('Guest invitation provisioning failed.', ['wedding_id' => $wedding->id, 'exception' => $exception::class]);
        }
    }

    public function invitedIndex(Request $request, ListInvitedWeddings $listInvitedWeddings, AuthenticationEntryContext $context): Response
    {
        $weddings = $listInvitedWeddings->handle($request->user());

        if ($context->peek($request, $request->user()) === AuthenticationEntry::Member) {
            $context->consume($request, $request->user());
        }

        $request->attributes->set(ResolveNavigationContext::class, 'invited-projects');

        return Inertia::render('dashboard', [
            'invitedWeddings' => $weddings,
        ]);
    }

    public function invitedShow(Request $request, Wedding $wedding, ResolveWeddingMembership $resolveWeddingMembership, AuthenticationEntryContext $context, ManageGuestInvitation $guestInvitation, BuildWeddingDashboardData $dashboard, ResolveNavigationContext $navigation): HttpResponse
    {
        abort_unless(BuildWeddingDashboardData::hasExactKey($wedding), 404);
        abort_unless($resolveWeddingMembership->handle($request->user(), $wedding)?->role === 'member', 403);

        return $this->show($request, $wedding, $context, $guestInvitation, $dashboard, $navigation);
    }
}
