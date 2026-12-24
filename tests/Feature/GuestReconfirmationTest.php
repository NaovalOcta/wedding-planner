<?php

use App\Actions\Guests\FakeGuestOtpTransport;
use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestProofDigests;
use App\Actions\Guests\GuestRsvpCapacity;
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
    $result = app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', $id, $input, '1');
    expect($result['state'])->toBe('accepted')->and($r->fresh()->change_count)->toBe($count)->and($g->fresh()->requires_reconfirmation)->toBeFalse()
        ->and($g->fresh()->reconfirmation_consumed_at)->not->toBeNull()->and($r->fresh()->responded_at->toDateTimeString())->toBe('2026-10-23 10:01:00')
        ->and($r->fresh()->confirmed_at->toDateTimeString())->toBe('2026-10-23 10:01:00');
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', $id, $input, '1')['state'])->toBe('recovered');
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input, '1'))->toThrow(ValidationException::class);
    expect(fn () => app(ManageGuestModeration::class)->handle($o, $w, $g, 'reissue'))->toThrow(ValidationException::class);
})->with([0, 1]);
test('exclusive expiry refuses then explicit reissue invalidates old authority without changing response', function () {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    $before = $r->fresh()->getAttributes();
    $this->travelTo(now()->parse('2026-10-24 09:59:00 UTC'));
    [$c,$p] = reconfirmProof($w, $g);
    $this->travelTo(now()->parse('2026-10-24 10:00:00 UTC'));
    $input = ['attendance_status' => 'hadir', 'pax_confirmed' => 2];
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input, '1'))->toThrow(ValidationException::class);
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'reissue');
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-25 10:00:00')->and($r->fresh()->getAttributes())->toBe($before);
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), $input, '1'))->toThrow(ValidationException::class);
    [$fresh,$proof] = reconfirmProof($w, $g->fresh());
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $fresh->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1')['state'])->toBe('accepted');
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
        expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2], '1'))->toThrow($failure === 'capacity' ? ValidationException::class : RuntimeException::class);
    } finally {
        Rsvp::flushEventListeners();
    }
    expect($g->fresh()->requires_reconfirmation)->toBeTrue()->and($g->fresh()->reconfirmation_consumed_at)->toBeNull()->and($g->fresh()->reconfirmation_reserved_pax)->toBe(2)->and($c->fresh()->consumed_at)->toBeNull()->and($r->fresh()->getAttributes())->toBe($before);
})->with(['capacity', 'persistence']);
test('grant caps at Jakarta wedding start and cannot resurrect after postponement', function () {
    [$o,$w,$t,$g] = reconfirmContext();
    app(UpdateWedding::class)->handle($o, $w, guestWeddingDates('2026-10-24', '2026-11-30'));
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-23 17:00:00');
    $this->travelTo(now()->parse('2026-10-23 17:00:00 UTC'));
    app(UpdateWedding::class)->handle($o, $w, guestWeddingDates('2026-11-30', '2026-11-30'));
    expect($g->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe('2026-10-23 17:00:00');
    [$c,$p] = reconfirmProof($w, $g->fresh());
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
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
    $proof = app(VerifyGuestPhone::class)->handle($w, $t, $c->id, 'guest-session', 'reconfirm', '012345', '1');
    expect(app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $proof['proof'], 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1')['state'])->toBe('accepted');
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
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, $session, (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    expect($g->fresh()->reconfirmation_consumed_at)->toBeNull()->and($c->fresh()->consumed_at)->toBeNull()->and($r->fresh()->getAttributes())->toBe($before);
})->with(['session', 'proof', 'invitation', 'grant-generation', 'guest-binding', 'moderation', 'removed', 'proof-expired', 'cancelled', 'started', 'inactive-owner']);
test('reconfirmation creates a first current response only when absent and preserves ordinary allowance', function () {
    [$o,$w,$t] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'UNCLEAR_IDENTITY');
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');
    [$c,$p] = reconfirmProof($w, $g->fresh());
    app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0], '1');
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
    expect(fn () => app(ReconfirmGuestRsvp::class)->handle($wedding, $credential['token'], $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
});

test('occupancy reports empty facts for a fresh wedding', function () {
    [$owner, $wedding] = guestRsvpContext();

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')))->toBe(['confirmed' => 0, 'reserved' => 0, 'review' => false]);
});

test('occupancy counts confirmed attendance and ignores removed and non-attending rows', function () {
    [$owner, $wedding] = guestRsvpContext();
    $first = Guest::factory()->verified('+62811000001')->for($wedding)->create();
    Rsvp::factory()->for($first)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $second = Guest::factory()->verified('+62811000002')->for($wedding)->create();
    Rsvp::factory()->for($second)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 3, 'change_count' => 1, 'responded_at' => now(), 'confirmed_at' => now()]);
    $absent = Guest::factory()->verified('+62811000003')->for($wedding)->create();
    Rsvp::factory()->for($absent)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $removed = Guest::factory()->verified('+62811000004')->for($wedding)->create();
    Rsvp::factory()->for($removed)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $removed, 'remove', 'ADMIN_CORRECTION');

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')))->toBe(['confirmed' => 5, 'reserved' => 0, 'review' => false]);
});

test('occupancy counts only pending unconsumed reservations whose expiry is in the future', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified('+62811000005')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => 3,
    ]);
    Guest::factory()->verified('+62811000006')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subDays(2), 'reconfirmation_expires_at' => now()->subHour(),
        'reconfirmation_reserved_pax' => 2,
    ]);
    Guest::factory()->verified('+62811000007')->for($wedding)->create([
        'requires_reconfirmation' => false, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_consumed_at' => now(), 'reconfirmation_reserved_pax' => null,
    ]);

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')))->toBe(['confirmed' => 0, 'reserved' => 3, 'review' => false]);
});

test('reservation boundary at the exact expiry instant no longer occupies capacity', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified('+62811000008')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHour(),
        'reconfirmation_reserved_pax' => 3,
    ]);

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')->addHour()->subSecond()))->toBe(['confirmed' => 0, 'reserved' => 3, 'review' => false]);
    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')->addHour()))->toBe(['confirmed' => 0, 'reserved' => 0, 'review' => false]);
});

test('pending reservation without reserved pax does not occupy capacity', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified('+62811000009')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => null,
    ]);

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')))->toBe(['confirmed' => 0, 'reserved' => 0, 'review' => false]);
});

test('malformed confirmed and reservation rows flag review rather than being normalized', function (string $row) {
    [$owner, $wedding] = guestRsvpContext();
    if ($row === 'pax-out-of-structural-bound') {
        $guest = Guest::factory()->verified('+62811000010')->for($wedding)->create();
        Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 6, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    } elseif ($row === 'reserved-out-of-bound') {
        Guest::factory()->verified('+62811000011')->for($wedding)->create([
            'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
            'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
            'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => 6,
        ]);
    } elseif ($row === 'pending-without-expiry') {
        Guest::factory()->verified('+62811000012')->for($wedding)->create([
            'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
            'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => null,
            'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => 1,
        ]);
    }

    expect(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC'))['review'])->toBeTrue();
})->with(['pax-out-of-structural-bound', 'reserved-out-of-bound', 'pending-without-expiry']);

test('bounded admission rejects a public allocation when confirmed occupancy meets the limit', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
    $guest = Guest::factory()->verified('+62811000013')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);

    expect(fn () => app(GuestRsvpCapacity::class)->handle($wedding, null, 'hadir', 1))->toThrow(ValidationException::class);
});

test('bounded admission rejects a public allocation when confirmed plus reserved occupancy meets the limit', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
    $first = Guest::factory()->verified('+62811000014')->for($wedding)->create();
    Rsvp::factory()->for($first)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $second = Guest::factory()->verified('+62811000015')->for($wedding)->create();
    Rsvp::factory()->for($second)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    Guest::factory()->verified('+62811000016')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => 3,
    ]);

    expect(fn () => app(GuestRsvpCapacity::class)->handle($wedding, null, 'hadir', 1))->toThrow(ValidationException::class);
});

test('restore reserves the historical confirmed pax before anyone else', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
    $other = Guest::factory()->verified('+62811000017')->for($wedding)->create();
    Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $target = Guest::factory()->verified('+62811000018')->for($wedding)->create();
    Rsvp::factory()->for($target)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 3, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'remove', 'ADMIN_CORRECTION');

    $restored = app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'restore');

    expect($restored->reconfirmation_reserved_pax)->toBe(3)
        ->and(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC')))->toBe(['confirmed' => 2, 'reserved' => 3, 'review' => false]);
});

test('restore falls back to one pax when no valid historical hadir response exists', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
    $target = Guest::factory()->verified('+62811000019')->for($wedding)->create();
    Rsvp::factory()->for($target)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'remove', 'ADMIN_CORRECTION');

    $restored = app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'restore');

    expect($restored->reconfirmation_reserved_pax)->toBe(1);
});

test('restore refuses when the reservation does not fit and preserves guest and absence of grant', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 4])->saveOrFail();
    foreach (range(1, 4) as $index) {
        $other = Guest::factory()->verified('+6281100020'.$index)->for($wedding)->create();
        Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    }
    $target = Guest::factory()->verified('+62811000205')->for($wedding)->create();
    Rsvp::factory()->for($target)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'remove', 'ADMIN_CORRECTION');
    $version = $target->fresh()->moderation_version;

    expect(fn () => app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'restore'))->toThrow(ValidationException::class);

    $fresh = $target->fresh();
    expect($fresh->removed_at)->not->toBeNull()->and($fresh->moderation_version)->toBe($version)
        ->and($fresh->reconfirmation_issued_at)->toBeNull()->and($fresh->reconfirmation_reserved_pax)->toBeNull();
});

test('unbounded capacity still records the reservation on restore', function () {
    [$owner, $wedding] = guestRsvpContext();
    expect($wedding->rsvp_capacity_enabled)->toBeFalse();
    $target = Guest::factory()->verified('+62811000025')->for($wedding)->create();
    Rsvp::factory()->for($target)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'remove', 'ADMIN_CORRECTION');

    $restored = app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'restore');

    expect($restored->reconfirmation_reserved_pax)->toBe(2)
        ->and(app(GuestRsvpCapacity::class)->occupancy($wedding, now('UTC'))['reserved'])->toBe(2);
});

test('explicit reissue after expiry reserves through current admission and fails closed when full', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 3])->saveOrFail();
    $other = Guest::factory()->verified('+62811000026')->for($wedding)->create();
    Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $extra = Guest::factory()->verified('+62811000027')->for($wedding)->create();
    Rsvp::factory()->for($extra)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $target = Guest::factory()->verified('+62811000028')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subDays(2), 'reconfirmation_expires_at' => now()->subDay(),
        'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => 1,
    ]);

    expect(fn () => app(ManageGuestModeration::class)->handle($owner, $wedding, $target, 'reissue'))->toThrow(ValidationException::class);
    expect($target->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe(now()->subDay()->toDateTimeString());
});

test('settings may keep historical confirmed pax above a newly reduced maximum', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified('+62811000029')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 4, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $wedding->forceFill(['rsvp_max_pax' => 2, 'rsvp_capacity_enabled' => true, 'rsvp_capacity' => 4])->saveOrFail();

    expect(fn () => app(GuestRsvpCapacity::class)->validateSettings($wedding))->not->toThrow(ValidationException::class);
});

test('accepted reconfirmation consumes the reservation and marks the response confirmed', function () {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    expect($g->reconfirmation_reserved_pax)->toBe(2);
    $this->travel(1)->minutes();
    [$c,$p] = reconfirmProof($w, $g);

    $result = app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2], '1');

    $fresh = $g->fresh();
    expect($result['state'])->toBe('accepted')->and($fresh->requires_reconfirmation)->toBeFalse()
        ->and($fresh->reconfirmation_consumed_at)->not->toBeNull()->and($fresh->reconfirmation_reserved_pax)->toBeNull();
    expect(app(GuestRsvpCapacity::class)->occupancy($w, now('UTC')))->toBe(['confirmed' => 2, 'reserved' => 0, 'review' => false]);
});

test('declined reconfirmation releases the reservation and the response contributes zero', function () {
    [$o,$w,$t,$g,$r] = reconfirmContext();
    $this->travel(1)->minutes();
    [$c,$p] = reconfirmProof($w, $g);

    $result = app(ReconfirmGuestRsvp::class)->handle($w, $t, $c->id, $p, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0], '1');

    $fresh = $g->fresh();
    expect($result['state'])->toBe('accepted')->and($fresh->requires_reconfirmation)->toBeFalse()
        ->and($fresh->reconfirmation_consumed_at)->not->toBeNull()->and($fresh->reconfirmation_reserved_pax)->toBeNull();
    expect($r->fresh()->attendance_status)->toBe('tidak_hadir')->and($r->fresh()->pax_confirmed)->toBe(0);
    expect(app(GuestRsvpCapacity::class)->occupancy($w, now('UTC')))->toBe(['confirmed' => 0, 'reserved' => 0, 'review' => false]);
});

test('legacy pending grant without reserved pax cannot reconfirm or consume authority', function () {
    [$o,$w,$t] = guestRsvpContext();
    $g = Guest::factory()->verified('+62811001001')->for($w)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHours(2), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_consumed_at' => null, 'reconfirmation_reserved_pax' => null,
    ]);
    Rsvp::factory()->for($g)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $challenge = guestPhoneChallenge($w, 'reconfirm', phone: '+62811001001', version: 2);
    $proof = str_repeat('a', 43);
    $challenge->forceFill(['reconfirmation_guest_id' => $g->id, 'reconfirmation_generation' => 1, 'verified_at' => now(), 'proof_expires_at' => now()->addMinutes(10), 'proof_digest' => app(GuestProofDigests::class)->proof($proof)])->saveOrFail();

    $exception = null;
    try {
        app(ReconfirmGuestRsvp::class)->handle($w, $t, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2], '1');
    } catch (ValidationException $e) {
        $exception = $e;
    }
    expect($exception)->toBeInstanceOf(ValidationException::class)->and($exception?->errors())->toHaveKeys(['reconfirmation']);

    expect($challenge->fresh()->consumed_at)->toBeNull()->and($g->fresh()->requires_reconfirmation)->toBeTrue()
        ->and($g->fresh()->reconfirmation_reserved_pax)->toBeNull();
});

test('bounded admission allows the reserved seat for its owner and clamps by remaining space', function () {
    [$o,$w] = guestRsvpContext();
    $w->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
    foreach (range(1, 3) as $index) {
        $other = Guest::factory()->verified('+6281100101'.$index)->for($w)->create();
        Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    }
    $target = Guest::factory()->verified('+62811001020')->for($w)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHour(),
        'reconfirmation_reserved_pax' => 2,
    ]);
    Rsvp::factory()->for($target)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);

    expect(fn () => app(GuestRsvpCapacity::class)->handle($w, null, 'hadir', 1))->toThrow(ValidationException::class);
    app(GuestRsvpCapacity::class)->handle($w, $target->id, 'hadir', 2);
    $unallocated = Guest::factory()->verified('+62811001030')->for($w)->create();
    expect(fn () => app(GuestRsvpCapacity::class)->handle($w, $unallocated->id, 'hadir', 2))->toThrow(ValidationException::class);
});

test('override is admitted against occupancy excluding its own confirmed contribution', function () {
    [$o,$w] = guestRsvpContext();
    $w->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
    $target = Guest::factory()->verified('+62811001040')->for($w)->create();
    Rsvp::factory()->for($target)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $other = Guest::factory()->verified('+62811001041')->for($w)->create();
    Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 3, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);

    app(GuestRsvpCapacity::class)->handle($w, $target->id, 'hadir', 2);
    expect(fn () => app(GuestRsvpCapacity::class)->handle($w, $target->id, 'hadir', 3))->toThrow(ValidationException::class);
});

test('remove releases the confirmed contribution and admission afterwards', function () {
    [$o,$w] = guestRsvpContext();
    $w->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
    $guest = Guest::factory()->verified('+62811001050')->for($w)->create();
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    expect(app(GuestRsvpCapacity::class)->occupancy($w, now('UTC'))['confirmed'])->toBe(2);

    app(ManageGuestModeration::class)->handle($o, $w, $guest, 'remove', 'ADMIN_CORRECTION');

    expect(app(GuestRsvpCapacity::class)->occupancy($w, now('UTC')))->toBe(['confirmed' => 0, 'reserved' => 0, 'review' => false]);
    app(GuestRsvpCapacity::class)->handle($w, null, 'hadir', 2);
});
