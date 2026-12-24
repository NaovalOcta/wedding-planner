<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\PurgeGuestVerification;
use App\Models\PhoneVerificationChallenge;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

test('I03 retention purges only expired evidence beyond forty-eight hours and preserves live authority or reconciliation', function () {
    [, $wedding] = guestRsvpContext();
    $records = [];
    foreach (['expired', 'recent', 'proof', 'recovery', 'unknown', 'pending'] as $state) {
        $challenge = guestPhoneChallenge($wedding);
        $challenge->forceFill(['issued_at' => now()->subHours($state === 'recent' ? 47 : 49), 'expires_at' => now()->subHours(46), 'provider_reference' => 'fake_accepted']);
        if ($state === 'proof') {
            $challenge->proof_expires_at = now()->addMinutes(5);
        }
        if ($state === 'recovery') {
            $challenge->recovery_expires_at = now()->addMinutes(5);
        }
        if ($state === 'unknown' || $state === 'pending') {
            $challenge->provider_reference = $state === 'unknown' ? 'delivery_unknown' : 'pending';
        }
        $challenge->saveOrFail();
        $records[$state] = $challenge;
    }

    $before = PhoneVerificationChallenge::query()->count();
    $counts = app(PurgeGuestVerification::class)->handle();

    expect($counts['challenges'])->toBe($before - PhoneVerificationChallenge::query()->count());
    $this->assertModelMissing($records['expired']);
    foreach (['recent', 'proof', 'recovery', 'unknown', 'pending'] as $state) {
        $this->assertModelExists($records[$state]);
    }
});

test('I04 reservation accounting keeps its rolling-window safety margin and purges at forty-eight hours', function () {
    [, $wedding, $token] = guestRsvpContext();
    app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
    $this->travel(24)->hours();
    app(PurgeGuestVerification::class)->handle();
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
    $this->travel(24)->hours();

    $this->artisan('guests:purge-verification')->expectsOutputToContain('Expired challenges:')->assertSuccessful();

    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
    IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
});

test('X08 account cleanup retains pseudonymous abuse reservations without retaining Guest challenge authority', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
    $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()->subDays(31)])->saveOrFail();

    app(PermanentlyDeleteAccount::class)->handle($owner);

    IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
    $this->assertModelMissing($owner);
    expect(json_encode(IsolatedGuestVerification::rows('guest_otp_request_reservations')->get()))->not->toContain('081234567890')->not->toContain('192.0.2.1');
});
