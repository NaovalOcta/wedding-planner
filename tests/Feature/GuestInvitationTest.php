<?php

use App\Actions\Guests\GuestRsvpEligibility;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Actions\Weddings\CancelWedding;
use App\Actions\Weddings\RestoreWedding;
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Actions\Weddings\UpdateWedding;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('L01 manual generation and repeated Copy retain the same secret generation and expiry', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    expect($wedding->fresh()->guest_invitation_token_hash)->toBeNull();

    $generated = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    $copy = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1);
    $again = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1);

    expect($generated)->toBe($copy)->toBe($again);
    expect($generated['expires_at'])->toBe('2026-11-30T17:00:00+00:00');
    expect($wedding->fresh()->getRawOriginal('guest_invitation_token_encrypted'))->not->toContain($generated['token']);
    expect($wedding->fresh()->toArray())->not->toHaveKeys(['guest_invitation_token_hash', 'guest_invitation_token_encrypted']);
    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 0);
    $this->assertDatabaseCount('rsvps', 0);
});

test('L02 RSVP closes exclusively at Jakarta midnight while invitation remains valid until its separate expiry', function (string $instant, bool $open, bool $available) {
    [, $wedding, $token] = guestRsvpContext();
    $this->travelTo(now()->parse($instant));
    $eligibility = app(GuestRsvpEligibility::class);

    if ($available) {
        $eligibility->invitation($wedding, $token, now('UTC'));
    } else {
        expect(fn () => $eligibility->invitation($wedding, $token, now('UTC')))->toThrow(ValidationException::class);
    }
    if ($open) {
        $eligibility->ordinary($wedding, now('UTC'));
    } else {
        expect(fn () => $eligibility->ordinary($wedding, now('UTC')))->toThrow(ValidationException::class);
    }
    $this->assertDatabaseCount('guests', 0);
})->with([
    ['2026-11-15 16:59:59 UTC', true, true], ['2026-11-15 17:00:00 UTC', false, true],
    ['2026-11-30 16:59:59 UTC', false, true], ['2026-11-30 17:00:00 UTC', false, false],
]);

test('L03 L04 recovery replaces the credential once and rejects stale generation', function () {
    [$owner, $wedding, $token] = guestRsvpContext();

    $new = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1);

    expect($new['token'])->not->toBe($token);
    expect($new['generation'])->toBe(2);
    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1))->toThrow(ValidationException::class);
    expect(fn () => app(GuestRsvpEligibility::class)->invitation($wedding->fresh(), $token, now('UTC')))->toThrow(ValidationException::class);
    expect($wedding->fresh()->rsvp_deadline_days_before)->toBe(15);
});

test('L07 current details update without rotation and shortened expiry never expands on postponement', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $updated = app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-11-20', '2026-11-20'));
    expect($updated->guest_invitation_expires_at->toIso8601String())->toBe('2026-11-20T17:00:00+00:00');

    $postponed = app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-12-20', '2026-12-20'));

    expect($postponed->guest_invitation_expires_at->toIso8601String())->toBe('2026-11-20T17:00:00+00:00');
    expect($postponed->venue)->toBe('Current venue');
    expect(app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1)['token'])->toBe($token);
});

test('L07 terminal expiry is retained even when the date writer runs only after the old link expired', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->travelTo(now()->parse('2026-11-30 17:00:00 UTC'));

    $updated = app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2027-02-01', '2027-02-01'));

    expect($updated->guest_invitation_invalidated_at)->not->toBeNull();
    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(ValidationException::class);
    $recovered = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1);
    expect($recovered['generation'])->toBe(2);
    expect($wedding->fresh()->guest_invitation_invalidated_at)->toBeNull();
});

test('L08 current persisted Owner authority is required before secret disclosure', function (string $role) {
    [$owner, $wedding] = guestRsvpContext();
    $membership = WeddingMember::query()->where('user_id', $owner->id)->firstOrFail();
    $role === 'missing' ? $membership->delete() : $membership->update(['role' => $role]);

    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(AuthorizationException::class);
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
})->with(['member', 'missing']);

test('L08 corrupt ciphertext fails safely without silent replacement', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->getConnection()->table('weddings')->where('id', $wedding->id)->update(['guest_invitation_token_encrypted' => 'corrupt']);

    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(ValidationException::class);
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
});

test('L08 retained previous encryption keys recover identical credentials and a lost key refuses copy', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $old = Crypt::getFacadeRoot();
    $rotated = new Encrypter(random_bytes(32), 'AES-256-CBC');
    $rotated->previousKeys([$old->getKey()]);
    try {
        Crypt::swap($rotated);
        expect(app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1)['token'])->toBe($token);
        $rotated->previousKeys([]);
        expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(ValidationException::class);
        expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
    } finally {
        Crypt::swap($old);
    }
});

test('G03 lifecycle synchronization reloads state and persists expiry without rotating credentials', function () {
    [, $wedding] = guestRsvpContext();
    $this->travelTo(now()->parse('2026-12-01 00:00:00 UTC'));

    expect(app(SyncWeddingLifecycle::class)->handle())->toBe(1);
    expect($wedding->fresh()->status)->toBe('Completed');
    expect($wedding->fresh()->guest_invitation_invalidated_at)->not->toBeNull();
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
});

test('G03 deadline offset writes retain credentials and use the current Wedding', function (mixed $offset, bool $valid) {
    [$owner, $wedding, $token] = guestRsvpContext();
    $settings = fn (mixed $value): array => ['max_pax_per_rsvp' => $wedding->rsvp_max_pax, 'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0, 'rsvp_deadline_days_before' => $value, 'expected_cycle' => $wedding->planning_cycle_version];

    if ($valid) {
        app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding->fresh(), $settings($offset));
        expect($wedding->fresh()->rsvp_deadline_days_before)->toBe($offset);
        expect(app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1)['token'])->toBe($token);
    } else {
        expect(fn () => app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding->fresh(), $settings($offset)))->toThrow(ValidationException::class);
        expect($wedding->fresh()->rsvp_deadline_days_before)->toBe(15);
    }
})->with([[1, true], [365, true], [0, false], [-1, false], [366, false], [1.5, false], ['malformed', false], [null, false]]);

test('G04 stale Planning does not authorize ordinary RSVP during or after the Wedding', function (string $instant) {
    [, $wedding] = guestRsvpContext();
    $this->travelTo(now()->parse($instant));

    expect(fn () => app(GuestRsvpEligibility::class)->ordinary($wedding, now('UTC')))->toThrow(ValidationException::class);
})->with(['2026-11-30 00:00:00 UTC', '2026-12-01 00:00:00 UTC']);

test('G04 cancelled deleted incomplete and invalid Weddings refuse ordinary RSVP', function (string $condition) {
    [, $wedding] = guestRsvpContext();
    match ($condition) {
        'cancelled' => $wedding->status = 'Cancelled',
        'deleted' => $wedding->deleted_at = now(), 'invalid' => $wedding->status = 'Unknown',
        'dates' => $wedding->wedding_end_date = '2026-11-01',
    };

    expect(fn () => app(GuestRsvpEligibility::class)->ordinary($wedding, now('UTC')))->toThrow(ValidationException::class);
})->with(['cancelled', 'deleted', 'invalid', 'dates']);

test('G04 required data and lifecycle govern Guest eligibility independently of legacy onboarding status', function () {
    [, $wedding] = guestRsvpContext();
    $wedding->onboarding_status = 'incomplete';
    $wedding->description = null;

    app(GuestRsvpEligibility::class)->ordinary($wedding, now('UTC'));

    expect(app(GuestRsvpEligibility::class)->viewEligible($wedding))->toBeTrue();
});

test('L07 internal cancellation and restoration cannot reactivate a terminal credential', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    app(CancelWedding::class)->handle($wedding);

    app(RestoreWedding::class)->handle($wedding);

    expect($wedding->fresh()->guest_invitation_invalidated_at)->not->toBeNull();
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(ValidationException::class);
    expect(fn () => app(GuestRsvpEligibility::class)->invitation($wedding->fresh(), $token, now('UTC')))->toThrow(ValidationException::class);
});

test('L08 a stale active Owner model cannot disclose credentials after account deactivation', function () {
    [$owner, $wedding] = guestRsvpContext();
    User::query()->whereKey($owner->id)->update(['account_status' => 'deactivated', 'deactivated_at' => now()]);

    expect(fn () => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'copy', 1))->toThrow(AuthorizationException::class);
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
});
