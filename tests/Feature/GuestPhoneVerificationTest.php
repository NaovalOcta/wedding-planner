<?php

use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\VerifyGuestPhone;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('I01 leading-zero six-digit verification issues one scoped ten-minute proof without creating identity', function () {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);

    $result = app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1');

    expect($result['proof'])->toHaveLength(43);
    expect($result['expires_at'])->toBe('2026-10-23T10:10:00+00:00');
    expect($challenge->fresh()->proof_digest)->toBe(hash('sha256', $result['proof']));
    expect($challenge->fresh()->otp_digest)->toBeNull();
    expect($challenge->fresh()->toArray())->not->toHaveKeys(['otp_digest', 'proof_digest', 'session_binding_hash', 'phone_normalized']);
    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 0);
    $this->assertDatabaseCount('rsvps', 0);
});

test('I02 invalid attempts persist and the fifth failure excludes even a subsequent correct code', function () {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);

    foreach (range(1, 5) as $attempt) {
        expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '999999', '1'))->toThrow(ValidationException::class);
        expect($challenge->fresh()->failed_attempts)->toBe($attempt);
    }

    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1'))->toThrow(ValidationException::class);
    expect($challenge->fresh()->failed_attempts)->toBe(5);
    expect($challenge->fresh()->verified_at)->toBeNull();
});

test('I02 OTP expiration is exclusive at five minutes', function (int $seconds, bool $valid) {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);
    $this->travel($seconds)->seconds();

    if ($valid) {
        expect(app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1')['proof'])->toHaveLength(43);
    } else {
        expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1'))->toThrow(ValidationException::class);
        expect($challenge->fresh()->verified_at)->toBeNull();
    }
})->with([[299, true], [300, false], [301, false]]);

test('I01 malformed codes count as failed verification and never create a proof', function (string $code) {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);

    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', $code, '1'))->toThrow(ValidationException::class);
    expect($challenge->fresh()->failed_attempts)->toBe(1);
    expect($challenge->fresh()->proof_digest)->toBeNull();
})->with(['12345', '0123456', '01234x', ' 012345', "012345\n"]);

test('I03 verification rejects mismatched scope generation or invalidation without granting authority', function (string $condition) {
    [$owner, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);
    $session = 'guest-session';
    $purpose = 'initial';
    match ($condition) {
        'session' => $session = 'foreign-session',
        'purpose' => $purpose = 'change',
        'wedding' => $wedding = Wedding::factory()->create(),
        'invalidated' => $challenge->forceFill(['invalidated_at' => now()])->saveOrFail(),
        'rotation' => $token = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1)['token'],
        'phone-tamper' => $challenge->forceFill(['phone_normalized' => '+6281234567891'])->saveOrFail(),
    };

    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, $session, $purpose, '012345', '1'))->toThrow(ValidationException::class);
    expect($challenge->fresh()->verified_at)->toBeNull();
})->with(['session', 'purpose', 'wedding', 'invalidated', 'rotation', 'phone-tamper']);

test('I03 change verification requires the exact current eligible moderation generation', function (string $condition) {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $challenge = guestPhoneChallenge($wedding, 'change', version: $guest->moderation_version);
    match ($condition) {
        'removed' => $guest->forceFill(['removed_at' => now(), 'moderation_version' => 1])->saveOrFail(),
        'pending' => $guest->forceFill(['requires_reconfirmation' => true, 'moderation_version' => 1])->saveOrFail(),
        'unverified' => $guest->forceFill(['phone_verified_at' => null])->saveOrFail(),
    };

    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'change', '012345', '1'))->toThrow(ValidationException::class);
    expect($challenge->fresh()->verified_at)->toBeNull();
})->with(['removed', 'pending', 'unverified']);

test('L02 initial verification cannot reopen View-Only RSVP', function () {
    [, $wedding, $token] = guestRsvpContext();
    $this->travelTo(now()->parse('2026-11-15 16:59:00 UTC'));
    $challenge = guestPhoneChallenge($wedding);
    $this->travel(60)->seconds();

    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1'))->toThrow(ValidationException::class);
    expect($challenge->fresh()->verified_at)->toBeNull();
});
