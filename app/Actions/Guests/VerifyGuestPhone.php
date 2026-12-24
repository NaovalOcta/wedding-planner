<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerifyGuestPhone
{
    public function __construct(private GuestRsvpEligibility $eligibility, private GuestProofDigests $digests, private LockGuestWedding $lock) {}

    /** @return array{proof: string, expires_at: string} */
    public function handle(Wedding $parent, #[\SensitiveParameter] string $invitation, string $challengeId, #[\SensitiveParameter] string $session, string $purpose, #[\SensitiveParameter] string $code, string $planningCycle): array
    {
        $result = DB::transaction(function () use ($parent, $invitation, $challengeId, $session, $purpose, $code, $planningCycle): array|string {
            $wedding = $this->lock->handle($parent);
            app(RequireCurrentWeddingCycle::class)->handle($wedding, $planningCycle);
            $now = now('UTC');
            $this->eligibility->invitation($wedding, $invitation, $now);
            if (! in_array($purpose, ['read', 'reconfirm'], true)) {
                $this->eligibility->ordinary($wedding, $now);
            }
            $challenge = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->lockForUpdate()->find($challengeId);
            if ($challenge === null || ! in_array($purpose, ['initial', 'change', 'read', 'reconfirm'], true)
                || $challenge->purpose !== $purpose
                || ! hash_equals($challenge->session_binding_hash, $this->digests->session($session))
                || ($purpose === 'initial' && $challenge->invitation_generation !== $wedding->guest_invitation_generation)
                || $challenge->invalidated_at !== null || $challenge->verified_at !== null || $challenge->consumed_at !== null
                || $challenge->failed_attempts >= 5 || $challenge->issued_at->gt($now)
                || $now->gte($challenge->expires_at) || $now->gte($challenge->issued_at->addMinutes(5))) {
                return 'Phone verification is unavailable or expired.';
            }
            if (! preg_match('/^[0-9]{6}$/D', $code) || ! is_string($challenge->otp_digest)
                || ! hash_equals($challenge->otp_digest, $this->digests->otp($challenge, $code))) {
                $challenge->failed_attempts++;
                if (! $challenge->save()) {
                    throw new \RuntimeException('Verification attempts could not be recorded.');
                }

                return 'The verification code is invalid.';
            }
            $guest = Guest::query()->where('wedding_id', $wedding->id)->where('phone_normalized', $challenge->phone_normalized)->lockForUpdate()->first();
            if ($purpose !== 'initial' || $guest !== null) {
                if ($guest === null || $guest->phone_verified_at === null || $guest->removed_at !== null
                    || ($guest->requires_reconfirmation && $purpose !== 'reconfirm') || ($purpose !== 'initial' && $guest->moderation_version !== $challenge->moderation_version)) {
                    return 'Phone verification is unavailable or expired.';
                }
            }
            if ($purpose === 'reconfirm') {
                if ($guest === null || $challenge->reconfirmation_guest_id !== $guest->id || $challenge->reconfirmation_generation !== $guest->reconfirmation_generation) {
                    return 'Phone verification is unavailable or expired.';
                }
                app(GuestReconfirmationGrant::class)->validate($wedding, $guest, $now);
            }
            $proof = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge->verified_at = $now;
            $challenge->proof_digest = $this->digests->proof($proof);
            $challenge->proof_expires_at = $now->toImmutable()->addMinutes(10);
            $challenge->otp_digest = null;
            $challenge->moderation_version = $guest->moderation_version ?? 0;
            if (! $challenge->save()) {
                throw new \RuntimeException('Verified authority could not be saved.');
            }

            return ['proof' => $proof, 'expires_at' => $challenge->proof_expires_at->toIso8601String()];
        }, 3);

        if (is_string($result)) {
            throw ValidationException::withMessages(['code' => $result]);
        }

        return $result;
    }
}
