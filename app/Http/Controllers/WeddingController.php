<?php

namespace App\Http\Controllers;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Weddings\ListInvitedWeddings;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Enums\AuthenticationEntry;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeddingController extends Controller
{
    public function dashboard(Request $request, AuthenticationEntryContext $context): Response|RedirectResponse
    {
        if ($context->peek($request, $request->user()) === AuthenticationEntry::Member) {
            $context->consume($request, $request->user());

            return to_route('invited-projects.index');
        }

        return Inertia::render('dashboard');
    }

    public function show(Request $request, Wedding $wedding): Response|RedirectResponse
    {
        Gate::authorize('view', $wedding);

        return Inertia::render('dashboard');
    }

    public function invitedIndex(Request $request, ListInvitedWeddings $listInvitedWeddings): Response
    {
        return Inertia::render('dashboard', [
            'invitedWeddings' => $listInvitedWeddings->handle($request->user()),
        ]);
    }

    public function invitedShow(Request $request, Wedding $wedding, ResolveWeddingMembership $resolveWeddingMembership): Response|RedirectResponse
    {
        abort_unless($resolveWeddingMembership->handle($request->user(), $wedding)?->role === 'member', 403);

        return $this->show($request, $wedding);
    }
}
