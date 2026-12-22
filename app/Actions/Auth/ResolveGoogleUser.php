<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class ResolveGoogleUser
{
    /**
     * Resolve a Google identity without automatic email-based linking.
     */
    public function handle(SocialiteUser $googleUser): User
    {
        $identity = GoogleProviderIdentity::from($googleUser);
        $providerUserId = $identity->subject;
        $email = $identity->email;

        return DB::transaction(function () use ($googleUser, $providerUserId, $email): User {
            // Candidate lookup is intentionally non-locking; the User row is
            // locked first and the exact subject is re-read under that lock.
            $candidate = UserAuthenticationIdentity::query()
                ->where('provider', 'google')
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($candidate !== null) {
                $user = User::query()->lockForUpdate()->find($candidate->user_id);
                $current = UserAuthenticationIdentity::query()->lockForUpdate()->find($candidate->id);

                if ($user === null
                    || $current === null
                    || $current->user_id !== $user->id
                    || $current->provider_user_id !== $providerUserId) {
                    throw ValidationException::withMessages([
                        'email' => __('Google authentication could not be completed.'),
                    ]);
                }

                if ($current->provider_email !== $email) {
                    $current->forceFill(['provider_email' => $email])->save();
                }

                return $user;
            }

            if (User::query()->where('email', $email)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('This email already has an account. Sign in with its existing method before linking Google.'),
                ]);
            }

            $user = new User([
                'name' => $googleUser->getName() ?: $email,
                'email' => $email,
            ]);
            $user->forceFill([
                'email_verified_at' => now(),
                'password' => null,
                'account_status' => AccountStatus::Active,
            ])->save();

            UserAuthenticationIdentity::create([
                'user_id' => $user->id,
                'provider' => 'google',
                'provider_user_id' => $providerUserId,
                'provider_email' => $email,
            ]);

            return $user;
        });
    }
}
