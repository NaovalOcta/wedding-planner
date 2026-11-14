<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\Wedding;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MutateGuestRsvp
{
    public function __construct(
        private GuestRsvpEligibility $eligibility,
        private GuestProofDigests $digests,
        private NormalizeIndonesianPhone $normalize,
        private GuestRsvpCapacity $capacity,
        private LockGuestWedding $lock,
    ) {}

    /**
     * RSVP persistence and one-use proof consumption share the current Wedding transaction.
     *
     * @param  array<string, mixed>  $input  Untrusted operation payload, validated again under the domain boundary.
     * @return array{state: string, attendance_status: string, pax_confirmed: int, change_count: int, responded_at: string, confirmed_at: string}
     */
    public function handle(Wedding $parent, #[\SensitiveParameter] string $invitation, string $challengeId, #[\SensitiveParameter] string $proof, #[\SensitiveParameter] string $session, string $operationId, string $purpose, array $input, string $planningCycle): array
    {
        $allowed = $purpose === 'initial' ? ['name', 'attendance_status', 'pax_confirmed'] : ['attendance_status', 'pax_confirmed'];
        if (! in_array($purpose, ['initial', 'change', 'reconfirm'], true) || array_diff(array_keys($input), $allowed) !== []
            || ! is_int($input['pax_confirmed'] ?? null) || ! is_string($input['attendance_status'] ?? null)
            || ($purpose === 'initial' && ! is_string($input['name'] ?? null)) || ! Str::isUuid($operationId)
            || ! preg_match('/^[A-Za-z0-9_-]{43}$/D', $proof) || $session === '') {
            throw ValidationException::withMessages(['rsvp' => 'The RSVP operation is invalid.']);
        }
        Validator::make($input, [
            'name' => $purpose === 'initial' ? ['required', 'string', 'max:255'] : ['prohibited'],
            'attendance_status' => ['required', 'in:hadir,tidak_hadir'],
            'pax_confirmed' => ['required', 'integer', 'min:0', 'max:5'],
        ])->validate();
        $payload = $this->digests->keyed([$purpose, $input['name'] ?? null, $input['attendance_status'], $input['pax_confirmed']]);

        try {
            return DB::transaction(function () use ($parent, $invitation, $challengeId, $proof, $session, $operationId, $purpose, $input, $payload, $planningCycle): array {
                $wedding = $this->lock->handle($parent);
                app(RequireCurrentWeddingCycle::class)->handle($wedding, $planningCycle);
                $challenge = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->lockForUpdate()->find($challengeId);
                if ($challenge === null || $challenge->purpose !== $purpose || $challenge->invalidated_at !== null
                    || ! hash_equals($challenge->session_binding_hash, $this->digests->session($session))
                    || ! is_string($challenge->proof_digest) || ! hash_equals($challenge->proof_digest, $this->digests->proof($proof))
                    || $challenge->verified_at === null || $challenge->proof_expires_at === null
                    || $this->normalize->handle($challenge->phone_normalized) !== $challenge->phone_normalized) {
                    $this->refuseProof();
                }

                $guests = Guest::query()->where('wedding_id', $wedding->id)->orderBy('id')->lockForUpdate()->get();
                $matches = $guests->where('phone_normalized', $challenge->phone_normalized);
                $guest = $matches->first();
                if ($matches->count() > 1 || ($guest !== null && ($guest->phone_verified_at === null || $guest->removed_at !== null || ($guest->requires_reconfirmation && $purpose !== 'reconfirm')))
                    || (in_array($purpose, ['change', 'reconfirm'], true) && ($guest === null || $guest->moderation_version !== $challenge->moderation_version))
                    || ($purpose === 'reconfirm' && ($challenge->reconfirmation_guest_id !== $guest->id || $challenge->reconfirmation_generation !== $guest->reconfirmation_generation))) {
                    throw ValidationException::withMessages(['rsvp' => 'This registration requires organizer assistance.']);
                }
                foreach ($guests as $legacy) {
                    if ($legacy->phone_normalized !== null) {
                        continue;
                    }
                    try {
                        $legacyPhone = $this->normalize->handle($legacy->phone_number ?? '');
                    } catch (ValidationException) {
                        if ($purpose === 'initial') {
                            throw ValidationException::withMessages(['rsvp' => 'Legacy registration identity requires organizer review.']);
                        }

                        continue;
                    }
                    if ($legacyPhone === $challenge->phone_normalized) {
                        throw ValidationException::withMessages(['rsvp' => 'This registration requires organizer assistance.']);
                    }
                }
                $rsvps = Rsvp::query()->whereIn('guest_id', $guests->modelKeys())->orderBy('id')->lockForUpdate()->get();
                $response = $guest === null ? null : $rsvps->firstWhere('guest_id', $guest->id);
                $now = now('UTC');
                if ($challenge->consumed_at !== null) {
                    if ($response === null || $challenge->completed_operation_id !== $operationId
                        || ! is_string($challenge->completed_payload_digest) || ! hash_equals($challenge->completed_payload_digest, $payload)
                        || $challenge->recovery_expires_at === null || $now->gte($challenge->recovery_expires_at)
                        || ! $this->eligibility->viewEligible($wedding)
                        || $guest->moderation_version !== $challenge->moderation_version
                        || $response->responded_at->gt($challenge->consumed_at) || $response->confirmed_at?->gt($challenge->consumed_at)
                        || $response->attendance_status !== $input['attendance_status'] || $response->pax_confirmed !== $input['pax_confirmed']) {
                        $this->refuseProof();
                    }

                    return $this->result($response, 'recovered');
                }
                if ($now->lt($challenge->verified_at) || $now->gte($challenge->proof_expires_at)
                    || $now->gte($challenge->verified_at->addMinutes(10))
                    || ($purpose === 'initial' && $challenge->invitation_generation !== $wedding->guest_invitation_generation)) {
                    $this->refuseProof();
                }
                $this->eligibility->invitation($wedding, $invitation, $now);
                if ($purpose === 'reconfirm') {
                    if ($this->capacity->reservedContribution($wedding, $guest->id, $now) < 1) {
                        throw ValidationException::withMessages(['reconfirmation' => 'Reconfirmation authority is unavailable or expired.']);
                    }
                    app(GuestReconfirmationGrant::class)->validate($wedding, $guest, $now);
                } else {
                    $this->eligibility->ordinary($wedding, $now);
                }
                if ($purpose === 'initial' && $response !== null) {
                    throw ValidationException::withMessages(['rsvp' => 'A response already exists. Use verified response management.']);
                }
                if (in_array($purpose, ['change', 'reconfirm'], true) && (($response === null && $purpose === 'change') || ($response !== null && (! in_array($response->change_count, [0, 1], true)
                    || $response->confirmed_at === null || $response->pax_confirmed === null
                    || ! in_array($response->attendance_status, ['hadir', 'tidak_hadir'], true)
                    || ($response->attendance_status === 'hadir'
                        ? ($response->pax_confirmed < 1 || $response->pax_confirmed > 5)
                        : $response->pax_confirmed !== 0))))) {
                    throw ValidationException::withMessages(['rsvp' => 'The response requires organizer assistance.']);
                }
                $this->capacity->handle($wedding, $guest?->id, $input['attendance_status'], $input['pax_confirmed']);
                $noChange = $purpose !== 'reconfirm' && $response !== null && $response->attendance_status === $input['attendance_status'] && $response->pax_confirmed === $input['pax_confirmed'];
                if (! $noChange && $purpose === 'change' && $response->change_count !== 0) {
                    throw ValidationException::withMessages(['rsvp' => 'The ordinary RSVP modification has already been used.']);
                }
                $acceptedAt = now('UTC');
                if ($purpose === 'reconfirm') {
                    app(GuestReconfirmationGrant::class)->validate($wedding, $guest, $acceptedAt);
                } else {
                    $this->eligibility->ordinary($wedding, $acceptedAt);
                }
                $this->eligibility->invitation($wedding, $invitation, $acceptedAt);
                if ($acceptedAt->gte($challenge->proof_expires_at) || $acceptedAt->gte($challenge->verified_at->addMinutes(10))) {
                    $this->refuseProof();
                }
                if ($guest === null) {
                    $guest = new Guest;
                    $guest->forceFill(['wedding_id' => $wedding->id, 'name' => trim($input['name'] ?? ''), 'phone_number' => $challenge->phone_normalized,
                        'phone_normalized' => $challenge->phone_normalized, 'phone_verified_at' => $challenge->verified_at, 'created_at' => $acceptedAt,
                        'moderation_version' => 0, 'requires_reconfirmation' => false]);
                    if (! $guest->save()) {
                        throw new \RuntimeException('Guest could not be saved.');
                    }
                }
                if (! $noChange) {
                    $response ??= new Rsvp;
                    $response->forceFill(['guest_id' => $guest->id, 'attendance_status' => $input['attendance_status'], 'pax_confirmed' => $input['pax_confirmed'],
                        'change_count' => $purpose === 'reconfirm' ? ($response->change_count ?? 0) : ($purpose === 'initial' ? 0 : 1), 'responded_at' => $acceptedAt, 'confirmed_at' => $acceptedAt]);
                    if (! $response->save()) {
                        throw new \RuntimeException('RSVP could not be saved.');
                    }
                }
                if ($purpose === 'reconfirm') {
                    $guest->requires_reconfirmation = false;
                    $guest->reconfirmation_consumed_at = $acceptedAt;
                    $guest->reconfirmation_reserved_pax = null;
                    if (! $guest->save()) {
                        throw new \RuntimeException('Reconfirmation could not be saved.');
                    }
                }
                $challenge->consumed_at = $acceptedAt;
                $challenge->completed_operation_id = $operationId;
                $challenge->completed_payload_digest = $payload;
                $challenge->moderation_version = $guest->moderation_version;
                $challenge->recovery_expires_at = $acceptedAt->toImmutable()->addMinutes(10);
                if (! $challenge->save()) {
                    throw new \RuntimeException('RSVP authority could not be consumed.');
                }

                return $this->result($response, $noChange ? 'unchanged' : 'accepted');
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'phone_verification_challenges_completed_operation_id_unique')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['rsvp' => 'The operation identifier has already been used. Start a fresh operation.']);
        }
    }

    private function refuseProof(): never
    {
        throw ValidationException::withMessages(['proof' => 'Verified authority is unavailable, stale, or expired.']);
    }

    /** @return array{state: string, attendance_status: string, pax_confirmed: int, change_count: int, responded_at: string, confirmed_at: string} */
    private function result(Rsvp $response, string $state): array
    {
        if ($response->confirmed_at === null || $response->pax_confirmed === null) {
            throw ValidationException::withMessages(['rsvp' => 'The response requires organizer assistance.']);
        }

        return ['state' => $state, 'attendance_status' => $response->attendance_status, 'pax_confirmed' => $response->pax_confirmed,
            'change_count' => $response->change_count, 'responded_at' => $response->responded_at->toIso8601String(), 'confirmed_at' => $response->confirmed_at->toIso8601String()];
    }
}
