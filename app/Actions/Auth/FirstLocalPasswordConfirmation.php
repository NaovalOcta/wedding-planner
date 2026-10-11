<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FirstLocalPasswordConfirmation
{
    public function begin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user !== null && ! $user->hasPasswordCapability(), 403);
        $subject = $user->authenticationIdentities()->where('provider', 'google')->value('provider_user_id');
        abort_unless(is_string($subject) && $subject !== '', 403);
        $request->session()->forget(['first_local_password_proof', 'google_sensitive_pending_user_id', 'google_sensitive_confirmation_user_id']);
        $request->session()->put('google_auth_intent', 'first_local_password');
        $request->session()->put('first_local_password_pending', [
            'user_id' => $user->id,
            'subject' => $subject,
            'session' => hash('sha256', $request->session()->getId()),
            'operation' => 'first_local_password',
            'operation_id' => Str::random(40),
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
    }

    public function bindOAuthState(Request $request): void
    {
        $state = $request->session()->get('state');
        abort_unless(is_string($state) && $state !== '', 403);
        $request->session()->put('first_local_password_pending.state_hash', hash('sha256', $state));
    }

    public function matchesCallback(Request $request): bool
    {
        $stateHash = $request->session()->get('first_local_password_pending.state_hash');
        $state = $request->input('state');

        return is_string($stateHash) && is_string($state) && hash_equals($stateHash, hash('sha256', $state));
    }

    public function validatePending(Request $request): void
    {
        $pending = $request->session()->get('first_local_password_pending');
        $user = $request->user();

        if (! is_array($pending) || $user === null || $user->hasPasswordCapability()
            || ($pending['user_id'] ?? null) !== $user->id
            || ($pending['operation'] ?? null) !== 'first_local_password'
            || ! is_string($pending['operation_id'] ?? null)
            || ! is_int($pending['expires_at'] ?? null)
            || $pending['expires_at'] <= now()->timestamp
            || ($pending['session'] ?? null) !== hash('sha256', $request->session()->getId())
            || ! is_string($pending['subject'] ?? null)
            || ! $user->authenticationIdentities()->where('provider', 'google')->where('provider_user_id', $pending['subject'])->exists()) {
            throw ValidationException::withMessages(['account' => __('Google confirmation did not match this account.')]);
        }
    }

    public function confirm(Request $request, string $subject): void
    {
        $this->validatePending($request);
        $pending = $request->session()->pull('first_local_password_pending');

        if ($pending['subject'] !== $subject) {
            throw ValidationException::withMessages(['account' => __('Google confirmation did not match this account.')]);
        }

        $request->session()->put('first_local_password_proof', [
            ...$pending,
            'operation' => 'first_local_password',
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
    }

    public function validate(Request $request, User $user): void
    {
        $proof = $request->session()->get('first_local_password_proof');

        if (! is_array($proof)
            || ($proof['user_id'] ?? null) !== $user->id
            || ($proof['operation'] ?? null) !== 'first_local_password'
            || ($proof['session'] ?? null) !== hash('sha256', $request->session()->getId())
            || ! is_int($proof['expires_at'] ?? null)
            || $proof['expires_at'] <= now()->timestamp
            || ! is_string($proof['subject'] ?? null)
            || ! $user->authenticationIdentities()->where('provider', 'google')->where('provider_user_id', $proof['subject'])->exists()) {
            throw ValidationException::withMessages(['account' => __('Confirm your linked Google account before adding a local password.')]);
        }
    }

    public function isReady(Request $request, User $user): bool
    {
        try {
            $this->validate($request, $user);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
