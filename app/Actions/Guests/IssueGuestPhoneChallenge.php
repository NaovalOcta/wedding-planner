<?php

namespace App\Actions\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class IssueGuestPhoneChallenge
{
    public function __construct(
        private LockGuestWedding $lock,
        private GuestRsvpEligibility $eligibility,
        private NormalizeIndonesianPhone $normalize,
        private GuestProofDigests $digests,
        private GuestOtpRequestBudget $budget,
        private GuestOtpTransport $transport,
    ) {}

    /** @return array{challenge_id: string, masked_phone: string, expires_at: string, resend_available_at: string, server_now: string} */
    public function handle(Wedding $parent, #[\SensitiveParameter] string $invitation, string $phoneInput, #[\SensitiveParameter] string $session, string $purpose, string $ip, string $planningCycle, ?string $previousId = null): array
    {
        $this->transport->assertAvailable();
        if (DB::transactionLevel() !== 0 || ! in_array($purpose, ['initial', 'change', 'read', 'reconfirm'], true) || $session === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }
        $phone = $this->normalize->handle($phoneInput);
        $packedIp = inet_pton($ip);
        $ip = $packedIp === false ? false : inet_ntop($packedIp);
        if ($ip === false) {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }
        try {
            [$challenge, $code, $cycle] = DB::transaction(function () use ($parent, $invitation, $phone, $session, $purpose, $ip, $previousId, $planningCycle): array {
                $wedding = $this->lock->handle($parent);
                app(RequireCurrentWeddingCycle::class)->handle($wedding, $planningCycle);
                $now = CarbonImmutable::now('UTC');
                $this->eligibility->invitation($wedding, $invitation, $now);
                if (! in_array($purpose, ['read', 'reconfirm'], true)) {
                    $this->eligibility->ordinary($wedding, $now);
                }
                if ($purpose === 'reconfirm') {
                    app(GuestReconfirmationGrant::class)->eligible($wedding, $now);
                }
                $previous = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->where('phone_normalized', $phone)->orderByDesc('issued_at')->orderByDesc('id')->lockForUpdate()->get();
                if ($previousId !== null) {
                    $requested = $previous->firstWhere('id', $previousId);
                    if ($requested === null || $requested->purpose !== $purpose || ! hash_equals($requested->session_binding_hash, $this->digests->session($session))) {
                        throw ValidationException::withMessages(['challenge_id' => 'The challenge is unavailable.']);
                    }
                }
                $latest = $previous->first();
                if ($latest !== null && $now->lt($latest->resend_available_at)) {
                    throw new HttpException(429, 'Please wait before requesting another code.', headers: ['Retry-After' => (string) max(1, (int) ceil($now->diffInSeconds($latest->resend_available_at, false)))]);
                }
                $this->budget->reserve($wedding->id, $phone, $ip, $now);
                foreach ($previous as $old) {
                    if ($old->consumed_at === null && $old->invalidated_at === null) {
                        $old->invalidated_at = $now;
                        if (! $old->save()) {
                            throw new \RuntimeException('Previous verification authority could not be replaced.');
                        }
                    }
                }
                $guest = Guest::query()->where('wedding_id', $wedding->id)->where('phone_normalized', $phone)->lockForUpdate()->first();
                $challenge = new PhoneVerificationChallenge;
                $challenge->forceFill(['wedding_id' => $wedding->id, 'phone_normalized' => $phone, 'purpose' => $purpose,
                    'session_binding_hash' => $this->digests->session($session), 'invitation_generation' => $purpose === 'initial' ? $wedding->guest_invitation_generation : null,
                    'moderation_version' => $guest->moderation_version ?? 0, 'issued_at' => $now, 'expires_at' => $now->addMinutes(5),
                    'resend_available_at' => $now->addSeconds(60), 'failed_attempts' => 0, 'provider_reference' => 'pending']);
                if ($purpose === 'reconfirm' && $guest !== null) {
                    $challenge->forceFill(['reconfirmation_guest_id' => $guest->id]);
                    $challenge->reconfirmation_generation = $guest->reconfirmation_generation;
                }
                $challenge->id = $challenge->newUniqueId();
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $challenge->otp_digest = $this->digests->otp($challenge, $code);
                if (! $challenge->save()) {
                    throw new \RuntimeException('Phone verification could not be saved.');
                }

                return [$challenge, $code, (string) $wedding->planning_cycle_version];
            }, 3);
        } catch (QueryException) {
            throw new HttpException(503, 'Phone verification storage is unavailable.');
        }
        if (! $this->challengeStillAlive($challenge->id, (int) $challenge->wedding_id, $cycle)) {
            // Reset raced the send boundary: suppress delivery. The committed
            // budget stays intact; the dead challenge can never authorize.
            PhoneVerificationChallenge::query()->whereKey($challenge->id)->update(['provider_reference' => 'suppressed']);

            throw new HttpException(503, 'Code delivery could not be confirmed. Please retry after the cooldown.');
        }
        try {
            $reference = $this->transport->send($challenge->id, $phone, $code);
        } catch (ProviderRejectedException) {
            PhoneVerificationChallenge::query()->whereKey($challenge->id)->update(['provider_reference' => 'rejected']);
            throw new HttpException(503, 'Code delivery could not be confirmed. Please retry after the cooldown.');
        } catch (Throwable) {
            PhoneVerificationChallenge::query()->whereKey($challenge->id)->update(['provider_reference' => 'delivery_unknown']);
            throw new HttpException(503, 'Code delivery could not be confirmed. Please retry after the cooldown.');
        } finally {
            unset($code);
        }
        PhoneVerificationChallenge::query()->whereKey($challenge->id)->update(['provider_reference' => $reference]);

        return ['challenge_id' => $challenge->id, 'masked_phone' => GuestReadData::mask($phone),
            'expires_at' => $challenge->expires_at->toIso8601String(), 'resend_available_at' => $challenge->resend_available_at->toIso8601String(), 'server_now' => now('UTC')->toIso8601String()];
    }

    /**
     * Final enforceable check before the external provider call. The Wedding
     * and the challenge are re-read under a short transaction; when the cycle
     * moved or the challenge no longer exists, delivery is refused.
     */
    private function challengeStillAlive(string $challengeId, int $weddingId, string $cycle): bool
    {
        return DB::transaction(function () use ($challengeId, $weddingId, $cycle): bool {
            $wedding = Wedding::query()->whereKey($weddingId)->lockForUpdate()->first();
            if ($wedding === null || (string) $wedding->planning_cycle_version !== $cycle) {
                return false;
            }

            return PhoneVerificationChallenge::query()->whereKey($challengeId)
                ->where('wedding_id', $wedding->id)->whereNull('invalidated_at')->whereNull('consumed_at')
                ->lockForUpdate()->exists();
        }, 3);
    }
}
