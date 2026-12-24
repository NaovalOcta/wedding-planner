<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commit one Google identity to the existing authenticated user.
 *
 * The provider exchange happens outside this action; only the atomic identity
 * write, epoch increment, remember-token rotation and selective revocation are
 * performed inside one database transaction.
 */
class LinkGoogleIdentity
{
    public function __construct(
        private PendingGoogleAccountLink $pending,
        private RevokeOtherAccountSessions $revokeOtherAccountSessions,
    ) {}

    /**
     * @param  array<string, mixed>  $operation
     */
    public function handle(User $actor, array $operation, string $subject, string $email, string $currentSessionId): User
    {
        return DB::transaction(function () use ($actor, $operation, $subject, $email, $currentSessionId): User {
            $user = User::query()->lockForUpdate()->find($actor->id);

            if ($user === null
                || $user->account_status !== AccountStatus::Active
                || ! $user->hasVerifiedEmail()
                || ! $user->hasPasswordCapability()) {
                throw ValidationException::withMessages([
                    'google_link' => __('Google account connection could not be completed. Please try again.'),
                ]);
            }

            $this->pending->assertOperationStillValid($user, $operation);

            if (UserAuthenticationIdentity::query()
                ->where('user_id', $user->id)
                ->where('provider', 'google')
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'google_link' => __('A Google account is already connected.'),
                ]);
            }

            if (UserAuthenticationIdentity::query()
                ->where('provider', 'google')
                ->where('provider_user_id', $subject)
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'google_link' => __('Google account cannot be connected. Use another account.'),
                ]);
            }

            if (User::query()
                ->where('email', $email)
                ->whereKeyNot($user->id)
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'google_link' => __('Google account cannot be connected. Use another account.'),
                ]);
            }

            try {
                UserAuthenticationIdentity::create([
                    'user_id' => $user->id,
                    'provider' => 'google',
                    'provider_user_id' => $subject,
                    'provider_email' => $email,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'google_link' => __('Google account cannot be connected. Use another account.'),
                ]);
            }

            $this->revokeOtherAccountSessions->handle($user, $currentSessionId);

            return $user;
        }, attempts: 3);
    }
}
