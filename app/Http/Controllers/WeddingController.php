<?php

namespace App\Http\Controllers;

use App\Actions\Weddings\CreateWedding;
use App\Http\Requests\Weddings\StoreWeddingRequest;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeddingController extends Controller
{
    /**
     * Store a new wedding and its creator-owner membership.
     */
    public function store(StoreWeddingRequest $request, CreateWedding $createWedding): RedirectResponse
    {
        $wedding = $createWedding->handle($request->user(), $request->weddingData());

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
}
