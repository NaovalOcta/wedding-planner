<?php

use App\Actions\Guests\GuestProofDigests;
use App\Actions\Guests\ManageGuestInvitation;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

/** @return array{User, Wedding, string} */
function guestRsvpContext(): array
{
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);

    return [$owner, $wedding->fresh(), $credential['token']];
}

function guestPhoneChallenge(Wedding $wedding, string $purpose = 'initial', string $phone = '+6281234567890', string $session = 'guest-session', string $code = '012345', ?int $version = null): PhoneVerificationChallenge
{
    $challenge = PhoneVerificationChallenge::factory()->for($wedding)->create([
        'purpose' => $purpose, 'phone_normalized' => $phone, 'invitation_generation' => $purpose === 'initial' ? $wedding->guest_invitation_generation : null,
        'moderation_version' => $version, 'session_binding_hash' => app(GuestProofDigests::class)->session($session),
    ]);
    $challenge->otp_digest = app(GuestProofDigests::class)->otp($challenge, $code);
    $challenge->saveOrFail();

    return $challenge;
}

/** @return array{PhoneVerificationChallenge, string} */
function guestVerifiedProof(Wedding $wedding, string $purpose = 'initial', string $phone = '+6281234567890', ?int $version = null): array
{
    $challenge = guestPhoneChallenge($wedding, $purpose, $phone, version: $version);
    $proof = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $challenge->forceFill(['verified_at' => now('UTC'), 'proof_digest' => app(GuestProofDigests::class)->proof($proof), 'proof_expires_at' => now('UTC')->addMinutes(10), 'otp_digest' => null])->saveOrFail();

    return [$challenge, $proof];
}

/** @return array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, venue: string, address: string, city: string, initial_guest_count?: int|null} */
function guestWeddingDates(string $start, string $end, array $overrides = []): array
{
    return array_merge(['wedding_name' => 'Current wedding', 'bride_name' => 'Bride', 'groom_name' => 'Groom', 'wedding_date' => $start,
        'wedding_end_date' => $end, 'venue' => 'Current venue', 'address' => 'Current address', 'city' => 'Jakarta', 'expected_cycle' => '1'], $overrides);
}
