<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Actions\Auth\FirstLocalPasswordConfirmation;
use App\Actions\Auth\ResolveGoogleUser;
use App\Enums\AuthenticationEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

class GoogleAuthenticationController extends Controller
{
    public function redirect(Request $request, AuthenticationEntryContext $context): RedirectResponse
    {
        $context->selected($request);
        $request->session()->forget(['first_local_password_pending', 'first_local_password_proof']);
        $request->session()->forget(['google_sensitive_pending_user_id', 'google_sensitive_confirmation_user_id']);
        $request->session()->put('google_auth_intent', 'login');

        return Socialite::driver('google')->redirect();
    }

    public function redirectForSensitiveAction(Request $request): RedirectResponse
    {
        $request->session()->forget(['first_local_password_pending', 'first_local_password_proof']);
        $request->session()->put('google_auth_intent', 'sensitive');
        $request->session()->put('google_sensitive_pending_user_id', $request->user()->id);

        return Socialite::driver('google')->redirect();
    }

    public function redirectForFirstLocalPassword(Request $request, FirstLocalPasswordConfirmation $confirmation): RedirectResponse
    {
        $confirmation->begin($request);

        $response = Socialite::driver('google')->redirect();
        $confirmation->bindOAuthState($request);

        return $response;
    }

    public function callback(
        Request $request,
        ResolveGoogleUser $resolveGoogleUser,
        DetermineAuthenticatedDestination $destination,
        AuthenticationEntryContext $context,
    ): RedirectResponse {
        if ($request->session()->get('google_auth_intent') === 'first_local_password') {
            $confirmation = app(FirstLocalPasswordConfirmation::class);

            if ($request->session()->has('first_local_password_pending') && ! $confirmation->matchesCallback($request)) {
                return redirect()->route('security.edit')->withErrors([
                    'account' => __('Google confirmation could not be completed. Please try again.'),
                ]);
            }

            try {
                $confirmation->validatePending($request);
                $googleUser = Socialite::driver('google')->user();
                $confirmation->confirm($request, (string) $googleUser->getId());
            } catch (Throwable) {
                $request->session()->forget(['state', 'google_auth_intent', 'first_local_password_pending', 'first_local_password_proof']);

                return redirect()->route('security.edit')->withErrors([
                    'account' => __('Google confirmation could not be completed. Please try again.'),
                ]);
            }

            $request->session()->forget('google_auth_intent');

            return redirect()->route('security.edit')->with('status', __('Google confirmation completed. You may now add a local password.'));
        }

        try {
            $googleUser = Socialite::driver('google')->user();

            if ($request->session()->get('google_auth_intent') === 'sensitive') {
                $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];

                if (! is_string($googleUser->getEmail()) || $googleUser->getEmail() === ''
                    || ! filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOL)) {
                    throw ValidationException::withMessages(['account' => __('Google did not provide a verified email address.')]);
                }

                $user = $request->user();
                $linkedSubject = $user?->authenticationIdentities()->where('provider', 'google')->value('provider_user_id');

                if ($user === null
                    || ! is_string($linkedSubject) || $linkedSubject === ''
                    || $googleUser->getId() !== $linkedSubject) {
                    $context->clear($request);
                    throw ValidationException::withMessages(['account' => __('Google reauthentication did not match this account.')]);
                }
            } else {
                $user = $resolveGoogleUser->handle($googleUser);
            }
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

        if ($user->hasPasswordCapability()) {
            $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));
        }

        $context->bindAndPromote($request, $user);

        return redirect()->to($destination->for($user, $request));
    }
}
