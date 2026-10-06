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
        $providerUserId = $googleUser->getId();
        $email = $googleUser->getEmail();
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];
        $emailVerified = filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOL);

        if (! $this->hasValidProviderSubject($providerUserId) || ! is_string($email) || $email === '' || ! $emailVerified) {
            throw ValidationException::withMessages([
                'email' => __('Google did not provide a verified email address.'),
            ]);
        }

        $email = mb_strtolower($email);

        return DB::transaction(function () use ($email, $googleUser, $providerUserId): User {
            $identity = UserAuthenticationIdentity::query()
                ->with('user')
                ->where('provider', 'google')
                ->where('provider_user_id', $providerUserId)
                ->lockForUpdate()
                ->first();

            if ($identity !== null) {
                return $identity->user;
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
            ]);

            return $user;
        });
    }

    private function hasValidProviderSubject(mixed $subject): bool
    {
        return is_string($subject) && $subject !== '';
    }
}
