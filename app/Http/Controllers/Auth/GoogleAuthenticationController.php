<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Actions\Auth\ResolveGoogleUser;
use App\Enums\AuthenticationEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

class GoogleAuthenticationController extends Controller
{
    public function redirect(Request $request, AuthenticationEntryContext $context): RedirectResponse
    {
        $context->selected($request);
        $request->session()->forget(['google_sensitive_pending_user_id', 'google_sensitive_confirmation_user_id']);
        $request->session()->put('google_auth_intent', 'login');

        return Socialite::driver('google')->redirect();
    }

    public function redirectForSensitiveAction(Request $request): RedirectResponse
    {
        $request->session()->put('google_auth_intent', 'sensitive');
        $request->session()->put('google_sensitive_pending_user_id', $request->user()->id);

        return Socialite::driver('google')->redirect();
    }

    public function callback(
        Request $request,
        ResolveGoogleUser $resolveGoogleUser,
        DetermineAuthenticatedDestination $destination,
        AuthenticationEntryContext $context,
    ): RedirectResponse {
        try {
            $user = $resolveGoogleUser->handle(Socialite::driver('google')->user());
        } catch (Throwable) {
            $sensitive = $request->session()->get('google_auth_intent') === 'sensitive';
            $entry = $sensitive ? null : $context->selected($request);
            $request->session()->forget([
                'google_auth_intent',
                'google_sensitive_pending_user_id',
                'google_sensitive_confirmation_user_id',
            ]);

            return redirect()->route($sensitive ? 'account.reactivate.show' : match ($entry) {
                AuthenticationEntry::Owner => 'login.owner',
                AuthenticationEntry::Member => 'login.member',
                default => 'login',
            })->withErrors([
                $sensitive ? 'account' : 'email' => __('Google authentication could not be completed.'),
            ]);
        }

        $intent = $request->session()->pull('google_auth_intent', 'login');

        if ($intent === 'sensitive') {
            $pendingUserId = $request->session()->pull('google_sensitive_pending_user_id');

            if ($request->user()?->id !== $user->id || $pendingUserId !== $user->id) {
                $context->clear($request);
                $request->session()->forget('google_sensitive_confirmation_user_id');

                return redirect()->route('account.reactivate.show')->withErrors([
                    'account' => __('Google reauthentication did not match this account.'),
                ]);
            }

            $request->session()->put('google_sensitive_confirmation_user_id', $user->id);

            return redirect()->route('account.reactivate.show')->with('status', __('Google reauthentication confirmed.'));
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $context->bindAndPromote($request, $user);

        return redirect()->to($destination->for($user));
    }
}
