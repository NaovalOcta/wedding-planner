<?php

namespace App\Actions\Auth;

use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Validated, trusted Google identity claims used by authentication flows.
 */
final class GoogleProviderIdentity
{
    private function __construct(
        public readonly string $subject,
        public readonly string $email,
    ) {}

    /**
     * @throws ValidationException when the provider did not supply a stable
     *                             subject or a verified, usable email address
     */
    public static function from(SocialiteUser $googleUser): self
    {
        $subject = $googleUser->getId();
        $email = $googleUser->getEmail();
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];
        $verified = $raw['email_verified'] ?? false;
        $isVerified = $verified === true || $verified === 1 || $verified === '1' || $verified === 'true';

        if (! self::hasValidSubject($subject)
            || ! $isVerified
            || ! self::hasValidEmail($email)) {
            throw ValidationException::withMessages([
                'email' => __('Google did not provide a verified email address.'),
            ]);
        }

        return new self($subject, mb_strtolower(trim($email)));
    }

    /**
     * Return verified provider metadata when available without failing a flow
     * whose own eligibility is based on the linked subject.
     */
    public static function verifiedEmailOrNull(SocialiteUser $googleUser): ?string
    {
        $email = $googleUser->getEmail();
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];
        $verified = $raw['email_verified'] ?? false;
        $isVerified = $verified === true || $verified === 1 || $verified === '1' || $verified === 'true';

        if (! $isVerified || ! self::hasValidEmail($email)) {
            return null;
        }

        return mb_strtolower(trim($email));
    }

    private static function hasValidSubject(mixed $subject): bool
    {
        return is_string($subject) && trim($subject) !== '' && mb_strlen($subject) <= 255;
    }

    private static function hasValidEmail(mixed $email): bool
    {
        return is_string($email)
            && mb_strlen(trim($email)) <= 255
            && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }
}
