<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Remove only the authenticated user's own Google identity.
 */
class UnlinkGoogleIdentity
{
    public function __construct(private RevokeOtherAccountSessions $revokeOtherAccountSessions) {}

    public function handle(User $actor, string $currentPassword, int $expectedVersion, string $currentSessionId): User
    {
        return DB::transaction(function () use ($actor, $currentPassword, $expectedVersion, $currentSessionId): User {
            $user = User::query()->lockForUpdate()->find($actor->id);

            if ($user === null
                || $user->account_status !== AccountStatus::Active
                || ! $user->hasVerifiedEmail()
                || ! $user->hasPasswordCapability()
                || (int) $user->auth_session_version !== $expectedVersion
                || ! Hash::check($currentPassword, (string) $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => __('The password is incorrect.'),
                ]);
            }

            $identity = UserAuthenticationIdentity::query()
                ->where('user_id', $user->id)
                ->where('provider', 'google')
                ->lockForUpdate()
                ->first();

            if ($identity === null) {
                throw ValidationException::withMessages([
                    'google_unlink' => __('No Google account is connected.'),
                ]);
            }

            $identity->delete();

            $this->revokeOtherAccountSessions->handle($user, $currentSessionId);

            return $user;
        }, attempts: 3);
    }
}
