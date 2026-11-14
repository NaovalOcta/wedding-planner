<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReadGuestRsvp
{
    public function __construct(private LockGuestWedding $lock, private GuestProofDigests $digests, private GuestRsvpEligibility $eligibility) {}

    /** @return array<string, mixed> */
    public function handle(Wedding $parent, string $challengeId, #[\SensitiveParameter] string $proof, #[\SensitiveParameter] string $session, #[\SensitiveParameter] ?string $invitation, string $planningCycle): array
    {
        return DB::transaction(function () use ($parent, $challengeId, $proof, $session, $invitation, $planningCycle): array {
            $wedding = $this->lock->handle($parent);
            app(RequireCurrentWeddingCycle::class)->handle($wedding, $planningCycle);
            $challenge = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->lockForUpdate()->find($challengeId);
            $now = now('UTC');
            if ($challenge === null || ! in_array($challenge->purpose, ['initial', 'change', 'read', 'reconfirm'], true)
                || $challenge->invalidated_at !== null || $challenge->verified_at === null || $challenge->verified_at->gt($now)
                || $challenge->proof_expires_at === null || $now->gte($challenge->proof_expires_at) || $now->gte($challenge->verified_at->addMinutes(10))
                || ! hash_equals($challenge->session_binding_hash, $this->digests->session($session))
                || ! is_string($challenge->proof_digest) || ! hash_equals($challenge->proof_digest, $this->digests->proof($proof))
                || ! $this->eligibility->viewEligible($wedding)
                || ($challenge->purpose === 'initial' && $challenge->consumed_at === null && $challenge->invitation_generation !== $wedding->guest_invitation_generation)) {
                throw ValidationException::withMessages(['proof' => 'Verified response access is unavailable or expired.']);
            }
            $guest = Guest::query()->where('wedding_id', $wedding->id)->where('phone_normalized', $challenge->phone_normalized)->lockForUpdate()->first();
            if ($guest === null || $guest->phone_verified_at === null || $guest->removed_at !== null || ($guest->requires_reconfirmation && $challenge->purpose !== 'reconfirm')
                || $guest->moderation_version !== $challenge->moderation_version) {
                throw ValidationException::withMessages(['rsvp' => 'Verified response access is unavailable.']);
            }
            $pending = $guest->requires_reconfirmation;
            if ($challenge->purpose === 'reconfirm') {
                $this->eligibility->invitation($wedding, $invitation ?? '', $now);
                if ($challenge->reconfirmation_guest_id !== $guest->id || $challenge->reconfirmation_generation !== $guest->reconfirmation_generation) {
                    throw ValidationException::withMessages(['proof' => 'Reconfirmation authority changed.']);
                }
                if ($pending) {
                    app(GuestReconfirmationGrant::class)->validate($wedding, $guest, $now);
                }
            }
            $response = Rsvp::query()->where('guest_id', $guest->id)->lockForUpdate()->first();
            $ordinary = true;
            try {
                $this->eligibility->ordinary($wedding, $now);
                $this->eligibility->invitation($wedding, $invitation ?? '', $now);
            } catch (ValidationException) {
                $ordinary = false;
            }

            $data = ['name' => $guest->name, 'masked_phone' => GuestReadData::mask($challenge->phone_normalized),
                'attendance_status' => $response?->attendance_status, 'pax_confirmed' => $response?->pax_confirmed,
                'remaining_changes' => $response === null ? 0 : max(0, 1 - $response->change_count),
                'state' => $pending ? 'pending_reconfirmation' : ($response === null ? 'no_response' : 'responded'),
                'can_change' => $ordinary && $response !== null && $response->change_count === 0 && $challenge->purpose === 'change' && $challenge->consumed_at === null];
            if ($challenge->purpose === 'reconfirm') {
                $data['can_reconfirm'] = $pending && $challenge->consumed_at === null;
                $data['reconfirmation_expires_at'] = $guest->reconfirmation_expires_at?->toIso8601String();
            }

            return $data;
        }, 3);
    }
}
