<?php

use App\Actions\Guests\CorrectGuestName;
use App\Actions\Guests\ListWeddingGuests;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\UpdateGuestCapacity;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('capacity settings refuse incompatible lowering and preserve dormant responses', function () {
    [$owner,$wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    foreach ([['max_pax_per_rsvp' => 1, 'capacity_enabled' => false, 'capacity' => null], ['max_pax_per_rsvp' => 2, 'capacity_enabled' => true, 'capacity' => 1]] as $input) {
        expect(fn () => app(UpdateGuestCapacity::class)->handle($owner, $wedding, $input))->toThrow(ValidationException::class);
    }
    $guest->forceFill(['requires_reconfirmation' => true])->saveOrFail();
    app(UpdateGuestCapacity::class)->handle($owner, $wedding, ['max_pax_per_rsvp' => 1, 'capacity_enabled' => true, 'capacity' => 1]);
    expect($wedding->fresh()->rsvp_max_pax)->toBe(1)->and($rsvp->fresh()->pax_confirmed)->toBe(2);
});

test('name correction refuses unsupported fields and preserves response', function (string $field) {
    [$owner,$wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create();
    $before = $rsvp->fresh()->getAttributes();
    expect(fn () => app(CorrectGuestName::class)->handle($owner, $wedding, $guest, ['name' => 'Corrected', $field => 'tampered']))->toThrow(ValidationException::class);
    app(CorrectGuestName::class)->handle($owner, $wedding, $guest, ['name' => 'Corrected']);
    expect($guest->fresh()->name)->toBe('Corrected')->and($rsvp->fresh()->getAttributes())->toBe($before);
})->with(['phone_number', 'email', 'guest_group', 'relationship', 'notes', 'wedding_id', 'phone_verified_at', 'moderation_version', 'created_at']);

test('override preserves allowance and responded time after deadline and no-op preserves confirmation', function () {
    [$owner,$wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 1, 'responded_at' => now(), 'confirmed_at' => now()]);
    $this->travelTo(now()->parse('2026-11-20 10:00:00 UTC'));
    app(OverrideGuestRsvp::class)->handle($owner, $wedding, $guest, ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    expect($rsvp->fresh()->change_count)->toBe(1)->and($rsvp->fresh()->responded_at->toDateTimeString())->toBe('2026-10-23 10:00:00')->and($rsvp->fresh()->confirmed_at->toDateTimeString())->toBe('2026-11-20 10:00:00');
    $this->travel(1)->minutes();
    app(OverrideGuestRsvp::class)->handle($owner, $wedding, $guest, ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    expect($rsvp->fresh()->confirmed_at->toDateTimeString())->toBe('2026-11-20 10:00:00');
    $guest->forceFill(['requires_reconfirmation' => true])->saveOrFail();
    expect(fn () => app(OverrideGuestRsvp::class)->handle($owner, $wedding, $guest, ['attendance_status' => 'hadir', 'pax_confirmed' => 1]))->toThrow(ValidationException::class);
});

test('whole wedding statistics distinguish groups and people independent of pagination', function () {
    [$owner,$wedding] = guestRsvpContext();
    foreach (['active', 'declined', 'none', 'removed', 'pending'] as $i => $state) {
        $g = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6281234'.str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'removed_at' => $state === 'removed' ? now() : null, 'requires_reconfirmation' => $state === 'pending']);
        if ($state !== 'none') {
            Rsvp::factory()->for($g)->create(['attendance_status' => $state === 'declined' ? 'tidak_hadir' : 'hadir', 'pax_confirmed' => $state === 'declined' ? 0 : 2]);
        }
    }
    $data = app(ListWeddingGuests::class)->handle($owner, $wedding, ['per_page' => 1]);
    expect($data['statistics'])->toMatchArray(['registered_groups' => 5, 'attending_groups' => 1, 'declining_groups' => 1, 'without_rsvp' => 1, 'removed_groups' => 1, 'pending_reconfirmation' => 1, 'attending_people' => 2]);
    expect($data['guests']['data'])->toHaveCount(1);
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    $data = app(ListWeddingGuests::class)->handle($member, $wedding, []);
    expect(json_encode($data))->not->toContain('+6281234000000')->not->toContain('removal_reason')->not->toContain('delivery_status');
    expect(fn () => app(ListWeddingGuests::class)->handle(User::factory()->create(), $wedding, []))->toThrow(AuthorizationException::class);
});

test('management writes deny completed lifecycle and revoked membership', function () {
    [$owner,$wedding] = guestRsvpContext();
    $g = Guest::factory()->for($wedding)->create();
    $this->travelTo(now()->parse('2026-12-02 UTC'));
    expect(fn () => app(CorrectGuestName::class)->handle($owner, $wedding, $g, ['name' => 'Changed']))->toThrow(ValidationException::class);
    $this->travelTo(now()->parse('2026-10-23 UTC'));
    WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
    expect(fn () => app(CorrectGuestName::class)->handle($owner,$wedding,$g,['name' => 'Changed']))->toThrow(AuthorizationException::class);
});
