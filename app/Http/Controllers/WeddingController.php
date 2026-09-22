<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\CancelWedding;
use App\Actions\Weddings\CreateWedding;
use App\Actions\Weddings\DeleteWedding;
use App\Actions\Weddings\ListAccessibleWeddings;
use App\Actions\Weddings\RestoreWedding;
use App\Actions\Weddings\UpdateWedding;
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
    public function dashboard(Request $request, ListAccessibleWeddings $listAccessibleWeddings): Response
    {
        return Inertia::render('dashboard', [
            'accessibleWeddings' => $listAccessibleWeddings->handle($request->user()),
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
    public function show(Wedding $wedding): Response
    {
        Gate::authorize('view', $wedding);

        return Inertia::render('dashboard');
    }

    /**
     * Cancel the specified wedding.
     */
    public function cancel(Request $request, Wedding $wedding, CancelWedding $cancelWedding): RedirectResponse
    {
        Gate::authorize('cancel', $wedding);

        $cancelWedding->handle($wedding);

        return to_route('weddings.show', $wedding);
    }

    /**
     * Restore the specified cancelled wedding.
     */
    public function restore(Request $request, Wedding $wedding, RestoreWedding $restoreWedding): RedirectResponse
    {
        Gate::authorize('restore', $wedding);

        $restoreWedding->handle($wedding);

        return to_route('weddings.show', $wedding);
    }

    /**
     * Soft delete the specified cancelled wedding.
     */
    public function destroy(Request $request, Wedding $wedding, DeleteWedding $deleteWedding): RedirectResponse
    {
        Gate::authorize('delete', $wedding);

        $deleteWedding->handle($wedding);

        return to_route('dashboard');
    }
}
