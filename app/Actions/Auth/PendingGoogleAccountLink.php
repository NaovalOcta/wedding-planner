<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Operation-bound proof for one Google account Linking attempt.
 *
 * The proof lives only in the server session and binds the authenticated
 * user, current session, verified credential, epoch and Socialite state.
 */
class PendingGoogleAccountLink
{
    public const INTENT = 'link';

    public const SESSION_KEY = 'google_account_link_pending';

    private const EXPIRY_SECONDS = 300;

    /**
     * @param  array{nav_origin?: string, nav_wedding?: string}  $returnContext
     */
    public function begin(Request $request, User $user, array $returnContext = []): void
    {
        $request->session()->forget([
            self::SESSION_KEY,
            'first_local_password_pending',
            'first_local_password_proof',
            'google_sensitive_pending_user_id',
            'google_sensitive_confirmation_user_id',
        ]);
        $request->session()->put('google_auth_intent', self::INTENT);
        $request->session()->put(self::SESSION_KEY, [
            'intent' => self::INTENT,
            'operation_id' => Str::random(40),
            'user_id' => $user->id,
            'session_binding' => $this->sessionBinding($request),
            'credential_binding' => $this->credentialBinding($user),
            'auth_session_version' => (int) $user->auth_session_version,
            'issued_at' => now()->timestamp,
            'expires_at' => now()->addSeconds(self::EXPIRY_SECONDS)->timestamp,
            'return_context' => $returnContext,
        ]);
    }

    public function bindOAuthState(Request $request): void
    {
        $state = $request->session()->get('state');

        if (! is_string($state) || $state === '') {
            throw ValidationException::withMessages([
                'google_link' => __('Google account connection could not be started.'),
            ]);
        }

        $request->session()->put(self::SESSION_KEY.'.state_hash', hash('sha256', $state));
    }

    public function matchesCallback(Request $request): bool
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        $stateHash = is_array($pending) ? ($pending['state_hash'] ?? null) : null;
        $state = $request->input('state');

        return is_string($stateHash)
            && is_string($state)
            && hash_equals($stateHash, hash('sha256', $state));
    }

    /**
     * Consume the matching operation exactly once before provider exchange.
     *
     * @return array<string, mixed>|null
     */
    public function consume(Request $request): ?array
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        $request->session()->forget('google_auth_intent');

        return is_array($pending) ? $pending : null;
    }

    /**
     * @param  array<string, mixed>|null  $pending
     */
    public function validateCallback(Request $request, ?array $pending): void
    {
        $user = $request->user();

        if ($user === null
            || ! is_array($pending)
            || ($pending['session_binding'] ?? null) !== $this->sessionBinding($request)) {
            throw ValidationException::withMessages([
                'google_link' => __('Google account connection could not be completed. Please try again.'),
            ]);
        }

        $this->assertOperationStillValid($user, $pending);
    }

    /**
     * Revalidate the operation against a locked, authoritative User row.
     *
     * @param  array<string, mixed>  $operation
     */
    public function assertOperationStillValid(User $user, array $operation): void
    {
        if (($operation['intent'] ?? null) !== self::INTENT
            || ($operation['user_id'] ?? null) !== $user->id
            || ($operation['credential_binding'] ?? null) !== $this->credentialBinding($user)
            || ($operation['auth_session_version'] ?? null) !== (int) $user->auth_session_version
            || ! is_int($operation['expires_at'] ?? null)
            || now()->timestamp >= $operation['expires_at']) {
            throw ValidationException::withMessages([
                'google_link' => __('Google account connection could not be completed. Please try again.'),
            ]);
        }
    }

    public function clear(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, 'state', 'google_auth_intent']);
    }

    private function sessionBinding(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }

    private function credentialBinding(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
