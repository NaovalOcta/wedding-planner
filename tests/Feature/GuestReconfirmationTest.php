<?php

use App\Actions\Guests\FakeGuestOtpTransport;
use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestProofDigests;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\ReconfirmGuestRsvp;
use App\Actions\Guests\VerifyGuestPhone;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});
/** @return array{User,Wedding,string,Guest,Rsvp} */
function reconfirmContext(int $count = 1): array
{
    [$o,$w,$t] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $r = Rsvp::factory()->for($g)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => $count, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'NOT_RECOGNIZED');
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');

    return [$o, $w, $t, $g->fresh(), $r];
}
/** @return array{PhoneVerificationChallenge,string} */
function reconfirmProof(Wedding $w, Guest $g): array
{
    [$c,$p] = guestVerifiedProof($w, 'reconfirm', version: $g->moderation_version);
    $c->forceFill(['reconfirmation_guest_id' => $g->id, 'reconfirmation_generation' => $g->reconfirmation_generation])->saveOrFail();

    return [$c, $p];
}
test('restore issues exclusive 24 hour grant and preserves historical response and repeated restore', function () {
    [$o,$w,,$g,$r] = reconfirmContext();
    $before = $r->fresh()->getAttributes();
    expect($g->removed_at)->toBeNull()->and($g->requires_reconfirmation)->toBeTrue()->and($g->moderation_version)->toBe(2)
        ->and($g->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-24 10:00:00')->and($g->reconfirmation_consumed_at)->toBeNull();
    $this->travel(2)->hours();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-24 10:00:00')->and($r->fresh()->getAttributes())->toBe($before);
});
test('reconfirmation same dormant values consumes once preserves counter and updates both times', function (int $count) {
    [$o,$w,$t,$g,$r] = reconfirmContext($count);
    $this->travel(1)->minutes();
    [$c,$p] = reconfirmProof($w, $g);
    $id = (string) Str::uuid();
    $input = ['attendance_status' => 'hadir', 'pax_confirmed' => 2];
    $result = app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', $id, $input);
    expect($result['state'])->toBe('accepted')->and($r->fresh()->change_count)->toBe($count)->and($g->fresh()->requires_reconfirmation)->toBeFalse()
        ->and($g->fresh()->reconfirmation_consumed_at)->not->toBeNull()->and($r->fresh()->responded_at->toDateTimeString())->toBe('2026-10-23 10:01:00')
        ->and($r->fresh()->confirmed_at->toDateTimeString())->toBe('2026-10-23 10:01:00');
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', $id, $input)['state'])->toBe('recovered');
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input))->toThrow(ValidationException::class);
    expect(fn () => app(ManageGuestModeration::class)->handle($o, $w, $g, 'reissue'))->toThrow(ValidationException::class);
})->with([0, 1]);
test('exclusive expiry refuses then explicit reissue invalidates old authority without changing response', function () {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    $before = $r->fresh()->getAttributes();
    $this->travelTo(now()->parse('2026-10-24 09:59:00 UTC'));
    [$c,$p] = reconfirmProof($w, $g);
    $this->travelTo(now()->parse('2026-10-24 10:00:00 UTC'));
    $input = ['attendance_status' => 'hadir', 'pax_confirmed' => 2];
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input))->toThrow(ValidationException::class);
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'reissue');
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-25 10:00:00')->and($r->fresh()->getAttributes())->toBe($before);
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input))->toThrow(ValidationException::class);
    [$fresh,$proof] = reconfirmProof($w, $g->fresh());
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $fresh->id, $proof, 'guest-session', (string) Str::uuid(), $input)['state'])->toBe('accepted');
});
test('failed capacity and failed persistence preserve pending grant proof response and count', function (string $failure) {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    $this->travel(1)->minutes();
    [$c,$p] = reconfirmProof($w, $g);
    $before = $r->fresh()->getAttributes();
    if ($failure === 'capacity') {
        $w->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 1])->saveOrFail();
    } else {
        Rsvp::updating(fn () => false);
    }
    try {
        expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2]))->toThrow($failure === 'capacity' ? ValidationException::class : RuntimeException::class);
    } finally {
        Rsvp::flushEventListeners();
    }
    expect($g->fresh()->requires_reconfirmation)->toBeTrue()->and($g->fresh()->reconfirmation_consumed_at)->toBeNull()->and($c->fresh()->consumed_at)->toBeNull()->and($r->fresh()->getAttributes())->toBe($before);
})->with(['capacity', 'persistence']);
test('grant caps at Jakarta wedding start and cannot resurrect after postponement', function () {
    [$o,$w,$t,$g] = reconfirmContext();
    app(UpdateWedding::class)->handle($o, $w, guestWeddingDates('2026-10-24', '2026-11-30'));
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-23 17:00:00');
    $this->travelTo(now()->parse('2026-10-23 17:00:00 UTC'));
    app(UpdateWedding::class)->handle($o, $w, guestWeddingDates('2026-11-30', '2026-11-30'));
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-23 17:00:00');
    [$c,$p] = reconfirmProof($w, $g->fresh());
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1]))->toThrow(ValidationException::class);
});
test('remove rollback on required intent failure preserves response and identity', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $r = Rsvp::factory()->for($g)->create();
    $before = $r->fresh()->getAttributes();
    GuestMessageDelivery::creating(fn () => false);
    try {
        expect(fn () => app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'ADMIN_CORRECTION'))->toThrow(RuntimeException::class);
    } finally {
        GuestMessageDelivery::flushEventListeners();
    }
    expect($g->fresh()->removed_at)->toBeNull()->and($g->fresh()->moderation_version)->toBe(0)->and($r->fresh()->getAttributes())->toBe($before);
});
test('fresh reconfirm OTP is allowed after ordinary deadline and remains generation bound', function () {
    [$o,$w,$t,$g] = reconfirmContext();
    $this->travelTo(now()->parse('2026-11-20 10:00:00 UTC'));
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'reissue');
    config(['guest-rsvp.transport' => 'fake']);
    app()->forgetInstance(GuestOtpTransport::class);
    $fake = app(GuestOtpTransport::class);
    expect($fake)->toBeInstanceOf(FakeGuestOtpTransport::class);
    // The production issuance API must run outside the enclosing test transaction.
    $c = guestPhoneChallenge($w, 'reconfirm', version: $g->fresh()->moderation_version);
    $c->forceFill(['reconfirmation_guest_id' => $g->id, 'reconfirmation_generation' => $g->fresh()->reconfirmation_generation])->saveOrFail();
    $c->otp_digest = app(GuestProofDigests::class)->otp($c, '012345');
    $c->saveOrFail();
    $proof = app(VerifyGuestPhone::class)->handle($w, $t, $c->id, 'guest-session', 'reconfirm', '012345');
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $proof['proof'], 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1])['state'])->toBe('accepted');
});

test('reconfirmation rejects stale scope invalid invitation and ineligible lifecycle without consumption', function (string $condition) {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    [$c,$p] = reconfirmProof($w, $g);
    $before = $r->fresh()->getAttributes();
    $session = 'guest-session';
    match ($condition) {
        'session' => $session = 'other-session', 'proof' => $p = str_repeat('a', 43), 'invitation' => $t = str_repeat('x', 43),
        'grant-generation' => $c->forceFill(['reconfirmation_generation' => 0])->saveOrFail(),
        'guest-binding' => $c->forceFill(['reconfirmation_guest_id' => null])->saveOrFail(),
        'moderation' => $g->forceFill(['moderation_version' => 99])->saveOrFail(),
        'removed' => $g->forceFill(['removed_at' => now()])->saveOrFail(),
        'proof-expired' => $c->forceFill(['proof_expires_at' => now()])->saveOrFail(),
        'cancelled' => $w->forceFill(['status' => 'Cancelled'])->saveOrFail(),
        'started' => $w->forceFill(['wedding_date' => '2026-10-23'])->saveOrFail(),
        'inactive-owner' => $o->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()])->saveOrFail(),
    };
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, $session, (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1]))->toThrow(ValidationException::class);
    expect($g->fresh()->reconfirmation_consumed_at)->toBeNull()->and($c->fresh()->consumed_at)->toBeNull()->and($r->fresh()->getAttributes())->toBe($before);
})->with(['session', 'proof', 'invitation', 'grant-generation', 'guest-binding', 'moderation', 'removed', 'proof-expired', 'cancelled', 'started', 'inactive-owner']);
test('reconfirmation creates a first current response only when absent and preserves ordinary allowance', function () {
    [$o,$w,$t] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'UNCLEAR_IDENTITY');
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');
    [$c,$p] = reconfirmProof($w, $g->fresh());
    app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    expect($g->rsvp()->count())->toBe(1)->and($g->rsvp->change_count)->toBe(0)->and($g->rsvp->confirmed_at)->not->toBeNull();
});

test('grant date ceiling remains monotonic even before the first shared invitation is generated', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'restore');
    app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-10-24', '2026-11-30'));
    expect($guest->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-23 17:00:00');
    $this->travelTo(now()->parse('2026-10-23 17:00:00 UTC'));
    app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-11-30', '2026-11-30'));
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    [$challenge,$proof] = reconfirmProof($wedding->fresh(), $guest->fresh());
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($wedding, $credential['token'], $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1]))->toThrow(ValidationException::class);
});
