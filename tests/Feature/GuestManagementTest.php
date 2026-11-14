<?php

use App\Actions\Guests\CorrectGuestName;
use App\Actions\Guests\ListWeddingGuests;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('capacity settings preserve grandfathered confirmed pax and dormant responses', function () {
    [$owner,$wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    // Lowering max_pax_per_rsvp must not reject grandfathered confirmed pax; capacity below confirmed occupancy is still refused.
    $settings = fn (int $maxPax, int $capacity): array => ['max_pax_per_rsvp' => $maxPax, 'capacity' => $capacity, 'rsvp_deadline_days_before' => 15, 'expected_cycle' => $wedding->planning_cycle_version];
    expect(fn () => app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding, $settings(2, 1)))->toThrow(ValidationException::class);
    app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding->fresh(), $settings(1, 0));
    expect($wedding->fresh()->rsvp_max_pax)->toBe(1)->and($rsvp->fresh()->pax_confirmed)->toBe(2);
    $guest->forceFill(['requires_reconfirmation' => true])->saveOrFail();
    app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding->fresh(), $settings(1, 1));
    expect($wedding->fresh()->rsvp_max_pax)->toBe(1)->and($rsvp->fresh()->pax_confirmed)->toBe(2)->and($wedding->fresh()->rsvp_capacity)->toBe(1);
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
    expect(fn () => app(CorrectGuestName::class)->handle($owner, $wedding, $g, ['name' => 'Changed']))->toThrow(AuthorizationException::class);
});

test('shared query scopes two weddings and paginates with a filtered total', function () {
    [$owner, $wedding] = guestRsvpContext();
    $other = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    $otherMember = WeddingMember::factory()->owner()->for(User::factory()->create())->for($other)->create();
    foreach (range(1, 30) as $i) {
        Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+628111111'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'name' => 'Alpha Guest '.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
    }
    foreach (range(1, 5) as $i) {
        Guest::factory()->verified()->for($other)->create(['phone_normalized' => '+628222222'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'name' => 'Beta Guest '.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
    }
    $first = app(ListWeddingGuests::class)->handle($owner, $wedding, ['page' => 1, 'per_page' => 25]);
    $second = app(ListWeddingGuests::class)->handle($owner, $wedding, ['page' => 2, 'per_page' => 25]);
    expect($first['guests']['total'])->toBe(30)->and($first['guests']['data'])->toHaveCount(25)->and($first['guests']['last_page'])->toBe(2);
    expect($second['guests']['data'])->toHaveCount(5)->and($second['guests']['total'])->toBe(30);
    expect(collect($first['guests']['data'])->pluck('name')->intersect(collect($second['guests']['data'])->pluck('name')))->toBeEmpty();
    $empty = app(ListWeddingGuests::class)->handle($owner, $wedding, ['page' => 3, 'per_page' => 25]);
    expect($empty['guests']['data'])->toBeEmpty()->and($empty['guests']['total'])->toBe(30);
    $all = collect($first['guests']['data'])->pluck('id')->merge(collect($second['guests']['data'])->pluck('id'));
    expect($all)->toHaveCount(30);
});

test('shared query sorts with a deterministic identifier tie breaker in both directions', function () {
    [$owner, $wedding] = guestRsvpContext();
    $created = Guest::factory()->verified()->for($wedding)->createMany([
        ['name' => 'Same Name', 'created_at' => now()->subDays(2), 'phone_normalized' => '+6283333000001'],
        ['name' => 'Same Name', 'created_at' => now()->subDays(2), 'phone_normalized' => '+6283333000002'],
        ['name' => 'Same Name', 'created_at' => now()->subDays(1), 'phone_normalized' => '+6283333000003'],
        ['name' => 'Another Name', 'created_at' => now()->subDays(3), 'phone_normalized' => '+6283333000004'],
    ]);
    $expectName = array_map('strval', [$created[3]->id, $created[0]->id, $created[1]->id, $created[2]->id]);
    $asc = app(ListWeddingGuests::class)->handle($owner, $wedding, ['sort' => 'name', 'direction' => 'asc', 'per_page' => 10]);
    expect(collect($asc['guests']['data'])->pluck('id')->all())->toBe($expectName);
    $desc = app(ListWeddingGuests::class)->handle($owner, $wedding, ['sort' => 'name', 'direction' => 'desc', 'per_page' => 10]);
    expect(collect($desc['guests']['data'])->pluck('id')->all())->toBe(array_reverse($expectName));
    $byId = app(ListWeddingGuests::class)->handle($owner, $wedding, ['sort' => 'created_at', 'direction' => 'asc', 'per_page' => 10]);
    expect(collect($byId['guests']['data'])->pluck('id')->all())->toBe($expectName);
    $byDefault = app(ListWeddingGuests::class)->handle($owner, $wedding, ['per_page' => 10]);
    expect(collect($byDefault['guests']['data'])->pluck('id')->all())->toBe(collect($created)->pluck('id')->map(fn ($id) => (string) $id)->all());
});

test('shared query state filter separates active dormant pending and removed guests', function () {
    [$owner, $wedding] = guestRsvpContext();
    $active = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000001']);
    Rsvp::factory()->for($active)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    $oversized = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000002']);
    Rsvp::factory()->for($oversized)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 6, 'change_count' => 0]);
    $declined = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000003']);
    Rsvp::factory()->for($declined)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    $pending = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000004', 'requires_reconfirmation' => true]);
    $removed = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000005', 'removed_at' => now()]);
    $plain = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6284444000006']);
    $ids = fn (array $filters) => collect(app(ListWeddingGuests::class)->handle($owner, $wedding, $filters + ['per_page' => 50])['guests']['data'])->pluck('id')->map(fn ($id) => (string) $id)->all();
    expect($ids(['state' => 'active']))->toBe([(string) $active->id, (string) $declined->id]);
    expect($ids(['state' => 'hadir']))->toBe([(string) $active->id]);
    expect($ids(['state' => 'tidak_hadir']))->toBe([(string) $declined->id]);
    expect($ids(['state' => 'pending']))->toBe([(string) $pending->id]);
    expect($ids(['state' => 'removed']))->toBe([(string) $removed->id]);
    expect($ids(['state' => 'without_rsvp']))->toContain((string) $plain->id)->not->toContain((string) $oversized->id);
});

test('shared query member search cannot reach owner restricted contacts or notes', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Findable Person', 'phone_normalized' => '+6285555000001', 'email' => 'hidden@example.test', 'notes' => 'secret notes']);
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    $memberHit = app(ListWeddingGuests::class)->handle($member, $wedding, ['search' => '+6285555000001']);
    expect($memberHit['guests']['data'])->toHaveCount(0);
    expect(json_encode($memberHit))->not->toContain('hidden@example.test')->not->toContain('secret notes');
    $ownerHit = app(ListWeddingGuests::class)->handle($owner, $wedding, ['search' => '+6285555000001']);
    expect($ownerHit['guests']['data'])->toHaveCount(1);
    $nameHit = app(ListWeddingGuests::class)->handle($member, $wedding, ['search' => 'Findable']);
    expect($nameHit['guests']['data'])->toHaveCount(1);
});

test('shared query search treats the wildcard percent as data not a wildcard', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified()->for($wedding)->create(['name' => '100% Confirmed', 'phone_normalized' => '+6286666000001']);
    Guest::factory()->verified()->for($wedding)->create(['name' => '1000 Confirmed', 'phone_normalized' => '+6286666000002']);
    $data = app(ListWeddingGuests::class)->handle($owner, $wedding, ['search' => '100%']);
    expect($data['guests']['data'])->toHaveCount(1)->and($data['guests']['data'][0]['name'])->toBe('100% Confirmed');
    $percentFree = app(ListWeddingGuests::class)->handle($owner, $wedding, ['search' => '100_']);
    expect($percentFree['guests']['data'])->toHaveCount(0);
});

test('shared query reports reserved occupancy for pending allocations', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6287777000001', 'requires_reconfirmation' => true, 'reconfirmation_issued_at' => now(), 'reconfirmation_expires_at' => now()->addHours(3), 'reconfirmation_reserved_pax' => 3]);
    $data = app(ListWeddingGuests::class)->handle($owner, $wedding, ['per_page' => 1]);
    expect($data['statistics']['reserved_pax'])->toBe(3)->and($data['statistics']['pending_reconfirmation'])->toBe(1);
});

test('shared query search and state filters combine without leaking across weddings', function () {
    [$owner, $wedding] = guestRsvpContext();
    $kept = Guest::factory()->verified()->for($wedding)->create(['name' => 'Keep Target', 'phone_normalized' => '+6288888000001']);
    Rsvp::factory()->for($kept)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Keep Miss', 'phone_normalized' => '+6288888000002', 'removed_at' => now()]);
    $other = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    $otherOwner = User::factory()->create();
    WeddingMember::factory()->owner()->for($otherOwner)->for($other)->create();
    $foreign = Guest::factory()->verified()->for($other)->create(['name' => 'Keep Target', 'phone_normalized' => '+6288888000003']);
    Rsvp::factory()->for($foreign)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    $data = app(ListWeddingGuests::class)->handle($owner, $wedding, ['search' => 'Keep', 'state' => 'hadir']);
    expect($data['guests']['data'])->toHaveCount(1)->and($data['guests']['data'][0]['id'])->toBe((string) $kept->id);
    $removed = app(ListWeddingGuests::class)->handle($owner, $wedding, ['search' => 'Keep', 'state' => 'removed']);
    expect($removed['guests']['data'])->toHaveCount(1)->and($removed['guests']['total'])->toBe(1);
});
