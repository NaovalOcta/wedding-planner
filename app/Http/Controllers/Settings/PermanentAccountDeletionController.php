<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PermanentlyDeleteAccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PermanentAccountDeletionController extends Controller
{
    public function show(Request $request): Response
    {
        abort_unless($request->user()->isEligibleForPermanentDeletion(), 403);

        return Inertia::render('auth/permanent-account-deletion', [
            'requiresGoogleReauthentication' => ! $request->user()->hasPasswordCapability(),
        ]);
    }

    public function destroy(
        PermanentlyDeleteAccountRequest $request,
        PermanentlyDeleteAccount $permanentlyDeleteAccount,
    ): RedirectResponse {
        $permanentlyDeleteAccount->handle($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('Your account was permanently deleted.'));
    }
}
