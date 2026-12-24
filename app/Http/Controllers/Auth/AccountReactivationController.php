<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Actions\Auth\ReactivateAccount;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountReactivationController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('auth/reactivate-account', [
            'canReactivate' => $request->user()->mayReactivate(),
            'canPermanentlyDelete' => $request->user()->isEligibleForPermanentDeletion(),
            'reactivationDeadline' => $request->user()->reactivationDeadline()?->toIso8601String(),
            'requiresGoogleReauthentication' => ! $request->user()->hasPasswordCapability(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(
        Request $request,
        ReactivateAccount $reactivateAccount,
        DetermineAuthenticatedDestination $destination,
        AuthenticationEntryContext $context,
    ): RedirectResponse {
        $user = $reactivateAccount->handle($request->user());
        $request->session()->regenerate();
        $context->promote($request, $user);

        return redirect()->to($destination->for($user, $request));
    }
}
