<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\FirstLocalPasswordConfirmation;
use App\Actions\Auth\RevokeAccountSessions;
use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\SetLocalPasswordRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request, FirstLocalPasswordConfirmation $confirmation): Response
    {
        $user = $request->user();
        $hasLocalPassword = $user->hasPasswordCapability();
        $googleIdentity = $user->authenticationIdentities()->where('provider', 'google')->first();
        $hasGoogleIdentity = $googleIdentity !== null && $googleIdentity->provider_user_id !== '';
        $eligibleForGoogleActions = $user->account_status === AccountStatus::Active && $user->hasVerifiedEmail();
        $canSetLocalPassword = ! $hasLocalPassword && $eligibleForGoogleActions && $hasGoogleIdentity;
        $props = [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'hasLocalPassword' => $hasLocalPassword,
            'canSetLocalPassword' => $canSetLocalPassword,
            'firstLocalPasswordConfirmationReady' => $canSetLocalPassword && $confirmation->isReady($request, $user),
            'status' => $request->session()->get('status'),
            'connectedAccounts' => [
                'google' => [
                    'connected' => $hasGoogleIdentity,
                    'email' => $googleIdentity?->provider_email,
                    'canLink' => ! $hasGoogleIdentity && $hasLocalPassword && $eligibleForGoogleActions,
                    'canUnlink' => $hasGoogleIdentity && $hasLocalPassword && $eligibleForGoogleActions,
                    'unlinkBlockedReason' => $hasGoogleIdentity && ! $hasLocalPassword ? 'local_password_required' : null,
                ],
            ],
        ];

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, RevokeAccountSessions $revokeAccountSessions): RedirectResponse
    {
        $snapshot = $request->user();
        $changed = $snapshot->getConnection()->transaction(function () use ($snapshot, $request, $revokeAccountSessions): bool {
            $user = User::query()->lockForUpdate()->findOrFail($snapshot->id);

            abort_unless($user->account_status === AccountStatus::Active && $user->hasVerifiedEmail(), 403);

            if ($user->password !== $snapshot->password
                || ! Hash::check($request->validated('current_password'), (string) $user->password)) {
                return false;
            }

            if (! $user->forceFill([
                'password' => $request->validated('password'),
                'remember_token' => Str::random(60),
            ])->save()) {
                throw new RuntimeException('Password could not be saved.');
            }

            $revokeAccountSessions->handle($user, true);

            return true;
        });

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', $changed
            ? __('Password updated. Please log in again on all devices.')
            : "Password akun telah berubah\n\nPassword akun Anda telah berubah saat permintaan ini diproses, kemungkinan melalui sesi atau perangkat lain.\n\nDemi keamanan, silakan login kembali.\n\nJika Anda tidak melakukan atau tidak mengenali perubahan password tersebut, gunakan fitur Lupa Password untuk memulihkan akses dan segera hubungi tim dukungan melalui kanal resmi aplikasi.");
    }

    /**
     * Add the first local password for an eligible Google-authenticated user.
     */
    public function store(SetLocalPasswordRequest $request, FirstLocalPasswordConfirmation $confirmation): RedirectResponse
    {
        $snapshot = $request->user();
        $snapshot->getConnection()->transaction(function () use ($snapshot, $request, $confirmation): void {
            $user = User::query()->lockForUpdate()->findOrFail($snapshot->id);
            abort_unless(! $user->hasPasswordCapability()
                && $user->account_status === AccountStatus::Active
                && $user->hasVerifiedEmail(), 403);
            $confirmation->validate($request, $user);

            if (! $user->update(['password' => $request->validated('password')])) {
                throw new RuntimeException('Local password could not be saved.');
            }
        });
        $request->session()->forget('first_local_password_proof');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Local password added.')]);

        return back();
    }
}
