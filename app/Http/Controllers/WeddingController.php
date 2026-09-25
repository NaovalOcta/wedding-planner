<?php

namespace App\Http\Controllers;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Weddings\CompleteWeddingOnboarding;
use App\Actions\Weddings\CreateWedding;
use App\Actions\Weddings\ListAccessibleWeddings;
use App\Actions\Weddings\ResolveOwnedWedding;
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
     * Render the dashboard with every Wedding accessible through an active contextual membership.
     */
    public function dashboard(Request $request, ListAccessibleWeddings $listAccessibleWeddings, AuthenticationEntryContext $context, ResolveOwnedWedding $resolveOwnedWedding): Response|RedirectResponse
    {
        if ($context->consume($request, $request->user()) === AuthenticationEntry::Owner) {
            return $this->ownerDestination($resolveOwnedWedding->handle($request->user()));
        }

        return Inertia::render('dashboard', [
            'accessibleWeddings' => $listAccessibleWeddings->handle($request->user()),
        ]);
    }

    public function create(Request $request, ResolveOwnedWedding $resolveOwnedWedding): Response|RedirectResponse
    {
        $owned = $resolveOwnedWedding->handle($request->user());

        if ($owned['state'] !== 'none') {
            return $this->ownerDestination($owned);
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
    public function show(Request $request, Wedding $wedding): Response|RedirectResponse
    {
        Gate::authorize('view', $wedding);

        if ($request->user()->weddingMemberships()->where('wedding_id', $wedding->id)->where('role', 'owner')->exists()) {
            if ($wedding->onboarding_status === 'incomplete') {
                return to_route('weddings.onboarding.edit', $wedding);
            }

            abort_unless($wedding->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');
        }

        return Inertia::render('dashboard');
    }

    public function editOnboarding(Wedding $wedding): Response
    {
        Gate::authorize('update', $wedding);
        abort_unless($wedding->onboarding_status === 'incomplete', 409, 'This Wedding does not require onboarding.');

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

    /**
     * @param  array{state: 'none'|'active'|'trashed'|'multiple', wedding: Wedding|null}  $owned
     */
    private function ownerDestination(array $owned): RedirectResponse
    {
        if ($owned['state'] === 'none') {
            return to_route('weddings.onboarding.create');
        }

        abort_unless($owned['state'] === 'active', 409, 'Owned Wedding requires integrity review or recovery.');

        if ($owned['wedding']->onboarding_status === 'incomplete') {
            return to_route('weddings.onboarding.edit', $owned['wedding']);
        }

        abort_unless($owned['wedding']->onboarding_status === 'completed', 409, 'Wedding onboarding status requires reconciliation.');

        return to_route('weddings.show', $owned['wedding']);
    }
}
