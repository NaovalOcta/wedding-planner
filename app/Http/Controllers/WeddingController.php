<?php

namespace App\Http\Controllers;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Actions\Weddings\CompleteWeddingOnboarding;
use App\Actions\Weddings\CreateWedding;
use App\Actions\Weddings\ListInvitedWeddings;
use App\Actions\Weddings\ResolveOwnedWedding;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Actions\Weddings\UpdateWedding;
use App\Enums\AuthenticationEntry;
use App\Http\Requests\Weddings\CompleteWeddingOnboardingRequest;
use App\Http\Requests\Weddings\StoreWeddingRequest;
use App\Http\Requests\Weddings\UpdateWeddingRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeddingController extends Controller
{
    /**
     * Dispatch validated navigation intent or present explicit session recovery.
     */
    public function dashboard(Request $request, AuthenticationEntryContext $context, ResolveOwnedWedding $resolveOwnedWedding, DetermineAuthenticatedDestination $destination): Response|RedirectResponse
    {
        $entry = $context->effectiveEntry($request, $request->user());

        if ($entry === AuthenticationEntry::Owner) {
            return redirect()->to($destination->ownerDestination($resolveOwnedWedding->handle($request->user())));
        }

        if ($entry === AuthenticationEntry::Member) {
            return to_route('invited-projects.index');
        }

        return Inertia::render('dashboard', [
            'navigationRecovery' => true,
        ]);
    }

    public function create(Request $request, ResolveOwnedWedding $resolveOwnedWedding, DetermineAuthenticatedDestination $destination, AuthenticationEntryContext $context): Response|RedirectResponse
    {
        $owned = $resolveOwnedWedding->handle($request->user());

        if ($owned['state'] !== 'none') {
            return redirect()->to($destination->ownerDestination($owned));
        }

        if ($context->effectiveEntry($request, $request->user()) === AuthenticationEntry::Owner) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('weddings/onboarding', [
            'weddingId' => null,
            'onboardingInput' => [],
        ]);
    }

    /**
     * Store a new wedding and its creator-owner membership.
     */
    public function store(StoreWeddingRequest $request, CreateWedding $createWedding): RedirectResponse
    {
        $wedding = $createWedding->handle($request->user(), $request->weddingData());

        return to_route('weddings.show', $wedding);
    }

    /**
     * Update the specified wedding and synchronize its lifecycle status.
     */
    public function update(UpdateWeddingRequest $request, Wedding $wedding, UpdateWedding $updateWedding): RedirectResponse
    {
        $updateWedding->handle($wedding, $request->weddingData());

        return to_route('weddings.show', $wedding);
    }

    /**
     * Render the existing Wedding Project entry component for an authorized member.
     */
    public function show(Request $request, Wedding $wedding, AuthenticationEntryContext $context): Response|RedirectResponse
    {
        Gate::authorize('view', $wedding);
        $request->attributes->set('navigation_authorized_wedding_id', $wedding->id);

        $role = $request->user()->weddingMemberships()->where('wedding_id', $wedding->id)->value('role');

        if ($role === 'owner') {
            if ($wedding->onboarding_status === 'incomplete') {
                return to_route('weddings.onboarding.edit', $wedding);
            }

            abort_unless($wedding->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');
        }

        if ($context->effectiveEntry($request, $request->user())?->value === $role) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('dashboard', ['wedding' => $wedding]);
    }

    public function information(Request $request, Wedding $wedding): Response|RedirectResponse
    {
        Gate::authorize('view', $wedding);

        $role = $request->user()->weddingMemberships()->where('wedding_id', $wedding->id)->value('role');

        if ($role === 'owner') {
            if ($wedding->onboarding_status === 'incomplete') {
                return to_route('weddings.onboarding.edit', $wedding);
            }

            abort_unless($wedding->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');
        }

        return Inertia::render('weddings/information', [
            'wedding' => [
                'id' => $wedding->id,
                'wedding_name' => $wedding->wedding_name,
                'bride_name' => $wedding->bride_name,
                'groom_name' => $wedding->groom_name,
                'wedding_date' => $wedding->wedding_date->format('Y-m-d'),
                'wedding_end_date' => $wedding->wedding_end_date->format('Y-m-d'),
                'venue' => $wedding->venue,
                'city' => $wedding->city,
                'address' => $wedding->address,
                'description' => $wedding->description,
                'initial_guest_count' => $wedding->initial_guest_count,
            ],
            'permissions' => ['update' => Gate::allows('update', $wedding)],
        ]);
    }

    public function editOnboarding(Request $request, Wedding $wedding, AuthenticationEntryContext $context): Response
    {
        Gate::authorize('update', $wedding);
        abort_unless($wedding->onboarding_status === 'incomplete', 409, 'This Wedding does not require onboarding.');

        if ($context->effectiveEntry($request, $request->user()) === AuthenticationEntry::Owner) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('weddings/onboarding', [
            'weddingId' => $wedding->id,
            'onboardingInput' => [],
        ]);
    }

    public function completeOnboarding(CompleteWeddingOnboardingRequest $request, Wedding $wedding, CompleteWeddingOnboarding $completeWeddingOnboarding): RedirectResponse
    {
        $completeWeddingOnboarding->handle($request->user(), $wedding, $request->weddingData());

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

    public function invitedIndex(Request $request, ListInvitedWeddings $listInvitedWeddings, AuthenticationEntryContext $context): Response
    {
        $weddings = $listInvitedWeddings->handle($request->user());

        if ($context->effectiveEntry($request, $request->user()) === AuthenticationEntry::Member) {
            $context->consume($request, $request->user());
        }

        return Inertia::render('dashboard', [
            'invitedWeddings' => $weddings,
        ]);
    }

    public function invitedShow(Request $request, Wedding $wedding, ResolveWeddingMembership $resolveWeddingMembership, AuthenticationEntryContext $context): Response|RedirectResponse
    {
        abort_unless($resolveWeddingMembership->handle($request->user(), $wedding)?->role === 'member', 403);

        return $this->show($request, $wedding, $context);
    }
}
