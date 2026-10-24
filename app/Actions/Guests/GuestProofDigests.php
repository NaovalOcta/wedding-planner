<?php

namespace App\Actions\Guests;

use App\Models\PhoneVerificationChallenge;
use Illuminate\Support\Facades\Crypt;

class GuestProofDigests
{
    public function session(#[\SensitiveParameter] string $session): string
    {
        return $this->keyed(['session', $session]);
    }

    public function otp(PhoneVerificationChallenge $challenge, #[\SensitiveParameter] string $code): string
    {
        $parts = ['otp', $challenge->id, $challenge->wedding_id, $challenge->phone_normalized,
            $challenge->purpose, $challenge->session_binding_hash, $challenge->invitation_generation,
            $challenge->moderation_version, $code];
        if ($challenge->purpose === 'reconfirm') {
            $parts[] = $challenge->reconfirmation_guest_id;
            $parts[] = $challenge->reconfirmation_generation;
        }

        return $this->keyed($parts);
    }

    public function proof(#[\SensitiveParameter] string $proof): string
    {
        return hash('sha256', $proof);
    }

    /** @param array<array-key, mixed> $value */
    public function keyed(array $value): string
    {
        return hash_hmac('sha256', json_encode($value, JSON_THROW_ON_ERROR), Crypt::getKey());
    }
}
