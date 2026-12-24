<?php

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('Owner updates all settings atomically without rotating credentials or estimate', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['initial_guest_count' => 7, 'rsvp_deadline_days_before' => 15])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 20, 'max_pax_per_rsvp' => 3, 'rsvp_deadline_days_before' => 30])
        ->assertOk()->assertJsonPath('state', 'saved');

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_capacity_enabled)->toBeTrue()->and($fresh->rsvp_capacity)->toBe(20)
        ->and($fresh->rsvp_max_pax)->toBe(3)->and($fresh->rsvp_deadline_days_before)->toBe(30)
        ->and($fresh->initial_guest_count)->toBe(7)->and($fresh->guest_invitation_generation)->toBe(1);
});

test('zero capacity stores unlimited semantics without touching history', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 30, 'rsvp_max_pax' => 2, 'rsvp_deadline_days_before' => 20])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 0, 'max_pax_per_rsvp' => 4, 'rsvp_deadline_days_before' => 10])
        ->assertOk();

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_capacity_enabled)->toBeFalse()->and($fresh->rsvp_capacity)->toBeNull()->and($fresh->rsvp_max_pax)->toBe(4)->and($fresh->rsvp_deadline_days_before)->toBe(10);
});

test('member outsider and unauthenticated requests cannot update settings', function () {
    [$owner, $wedding] = guestRsvpContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $outsider = User::factory()->create();
    $payload = ['expected_cycle' => '1', 'capacity' => 10, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15];

    $this->actingAs($member)->patchJson(route('weddings.rsvp-settings.update', $wedding), $payload)->assertForbidden();
    $this->actingAs($outsider)->patchJson(route('weddings.rsvp-settings.update', $wedding), $payload)->assertForbidden();
    $this->patchJson(route('weddings.rsvp-settings.update', $wedding), $payload)->assertForbidden();

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_capacity)->not->toBe($payload['capacity'])->and($fresh->rsvp_max_pax)->toBe(2);
});

test('invalid field payloads are rejected without partial mutation', function (string $field, mixed $value) {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['rsvp_max_pax' => 2, 'rsvp_capacity_enabled' => true, 'rsvp_capacity' => 30, 'rsvp_deadline_days_before' => 15, 'initial_guest_count' => 7])->saveOrFail();
    $payload = ['expected_cycle' => '1', 'capacity' => 25, 'max_pax_per_rsvp' => 3, 'rsvp_deadline_days_before' => 30];
    $payload[$field] = $value;

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), $payload)->assertUnprocessable();

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_max_pax)->toBe(2)->and($fresh->rsvp_capacity_enabled)->toBeTrue()->and($fresh->rsvp_capacity)->toBe(30)
        ->and($fresh->rsvp_deadline_days_before)->toBe(15)->and($fresh->initial_guest_count)->toBe(7);
})->with([['capacity', -1], ['capacity', 2147483648], ['capacity', '20.5'], ['max_pax_per_rsvp', 0], ['max_pax_per_rsvp', 6], ['max_pax_per_rsvp', 'two'], ['rsvp_deadline_days_before', 0], ['rsvp_deadline_days_before', 366], ['rsvp_deadline_days_before', 1.5]]);

test('unsupported input fields are rejected without mutation', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['initial_guest_count' => 7, 'rsvp_deadline_days_before' => 15, 'rsvp_capacity_enabled' => true, 'rsvp_capacity' => 30])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 25, 'max_pax_per_rsvp' => 3, 'rsvp_deadline_days_before' => 30, 'initial_guest_count' => 1])->assertUnprocessable();

    expect($wedding->fresh()->initial_guest_count)->toBe(7)->and($wedding->fresh()->rsvp_capacity)->toBe(30)->and($wedding->fresh()->rsvp_deadline_days_before)->toBe(15);
});

test('capacity below confirmed occupancy is refused and every field stays unchanged', function () {
    [$owner, $wedding] = guestRsvpContext();
    for ($index = 1; $index <= 2; $index++) {
        $guest = Guest::factory()->verified('+6281200000'.$index)->for($wedding)->create();
        Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    }
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 30, 'rsvp_max_pax' => 2, 'rsvp_deadline_days_before' => 15])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 3, 'max_pax_per_rsvp' => 4, 'rsvp_deadline_days_before' => 45])->assertJsonValidationErrors('capacity');

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_capacity)->toBe(30)->and($fresh->rsvp_max_pax)->toBe(2)->and($fresh->rsvp_deadline_days_before)->toBe(15);
});

test('capacity equal to confirmed plus reserved occupancy is accepted', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified('+62812000020')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    Guest::factory()->verified('+62812000021')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_reserved_pax' => 2,
    ]);
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 30])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 4, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15])->assertOk();

    expect($wedding->fresh()->rsvp_capacity)->toBe(4);
});

test('max pax may be lowered below grandfathered confirmed occupancy', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified('+62812000030')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 4, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5, 'rsvp_max_pax' => 2])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 5, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15])->assertOk();

    expect($wedding->fresh()->rsvp_max_pax)->toBe(2)->and($guest->rsvp->fresh()->pax_confirmed)->toBe(4);
});

test('exact cycle failures produce 409 stale and 422 malformed without mutation', function (mixed $cycle, int $status) {
    [$owner, $wedding] = guestRsvpContext();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $payload = ['expected_cycle' => $cycle, 'capacity' => 0, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15];

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), $payload)->assertStatus($status);

    $fresh = $wedding->fresh();
    expect($fresh->planning_cycle_version)->toBe('2')->and($fresh->rsvp_max_pax)->toBe(2);
})->with(['1' => ['1', 409], 'max' => ['18446744073709551615', 409], '0' => ['0', 422], '01' => ['01', 422], '0999' => ['0999', 422], 'abc' => ['abc', 422], '18446744073709551616' => ['18446744073709551616', 422]]);

test('stale cycle under Inertia redirects to standalone settings with an error bag', function () {
    [$owner, $wedding] = guestRsvpContext();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);

    $this->actingAs($owner)->withHeaders(['X-Inertia' => 'true'])
        ->patch(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 0, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15])
        ->assertRedirect(route('weddings.rsvp-settings.show', $wedding))
        ->assertSessionHasErrors('expected_cycle');
});

test('Inertia requests receive a redirect to the settings host after commit', function () {
    [$owner, $wedding] = guestRsvpContext();

    $this->actingAs($owner)->withHeaders(['X-Inertia' => 'true'])
        ->patch(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 0, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15])
        ->assertRedirect(route('weddings.rsvp-settings.show', $wedding));

    expect($wedding->fresh()->rsvp_deadline_days_before)->toBe(15);
});

test('contextual RSVP settings preserve the authorized Guest listing on each redirect', function (string $cycle, int $capacity, ?string $error) {
    [$owner, $wedding] = guestRsvpContext();
    $filters = ['state' => 'removed', 'sort' => 'name', 'page' => 2];
    $response = $this->actingAs($owner)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.rsvp-settings.update', ['wedding' => $wedding, 'return_to' => 'guests', ...$filters]), [
            'expected_cycle' => $cycle,
            'capacity' => $capacity,
            'max_pax_per_rsvp' => 2,
            'rsvp_deadline_days_before' => 15,
        ])
        ->assertRedirect(route('weddings.guests.index', ['wedding' => $wedding, ...$filters]))
        ->assertHeader('Referrer-Policy', 'no-referrer');

    if ($error !== null) {
        $response->assertSessionHasErrors($error);
    }
})->with([['1', 0, null], ['1', -1, 'capacity'], ['2', 0, 'expected_cycle']]);

test('validation conflict rolls back a capacity reservation admission', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified('+62812000040')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHour(), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_reserved_pax' => 3,
    ]);
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 3, 'rsvp_max_pax' => 2, 'rsvp_deadline_days_before' => 15])->saveOrFail();

    $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 2, 'max_pax_per_rsvp' => 1, 'rsvp_deadline_days_before' => 30])->assertJsonValidationErrors('capacity');

    $fresh = $wedding->fresh();
    expect($fresh->rsvp_capacity)->toBe(3)->and($fresh->rsvp_max_pax)->toBe(2)->and($fresh->rsvp_deadline_days_before)->toBe(15)
        ->and($guest->fresh()->reconfirmation_reserved_pax)->toBe(3);
});
