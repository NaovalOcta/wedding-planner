<?php

use App\Actions\Guests\BuildWeddingGuestQuery;
use App\Http\Middleware\GuestRsvpWeb;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

test('dashboard guest counts separate pending review and confirmed attendance', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $first = Guest::factory()->verified('+6281234567801')->for($wedding)->create();
    $second = Guest::factory()->verified('+6281234567802')->for($wedding)->create();
    $decline = Guest::factory()->verified('+6281234567803')->for($wedding)->create();
    $invalid = Guest::factory()->for($wedding)->create();
    Guest::factory()->for($wedding)->create();
    Guest::factory()->awaitingReconfirmation()->for($wedding)->create();
    Guest::factory()->removed()->for($wedding)->create();
    Rsvp::factory()->for($first)->create(['pax_confirmed' => 2]);
    Rsvp::factory()->for($second)->create(['pax_confirmed' => 3]);
    Rsvp::factory()->for($decline)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    Rsvp::factory()->for($invalid)->create();
    Guest::factory()->verified('+6281234567804')->create();

    $statistics = app(BuildWeddingGuestQuery::class)->statistics($wedding);
    expect($statistics['registered_groups'])->toBe(7)->and($statistics['removed_groups'])->toBe(1)
        ->and($statistics['pending_reconfirmation'])->toBe(1)->and($statistics['without_rsvp'])->toBe(1)
        ->and($statistics['attending_people'])->toBe(5);
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()->assertDontSee($first->phone_normalized)
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.guests.state', 'ready')
            ->where('dashboard.guests.data.totalGroups', 6)
            ->where('dashboard.guests.data.attendingGroups', 2)
            ->where('dashboard.guests.data.decliningGroups', 1)
            ->where('dashboard.guests.data.pendingGroups', 2)
            ->where('dashboard.guests.data.attendingPeople', 5)
            ->where('dashboard.guests.data.confirmationPercent', 33)
            ->where('dashboard.guests.data.requiresReview', true));
    $invalid->forceFill(['phone_normalized' => '+6281234567805', 'phone_verified_at' => now()])->save();
    $invalid->rsvp()->update(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.guests.data.pendingGroups', 2)->where('dashboard.guests.data.decliningGroups', 2)
        ->where('dashboard.guests.data.requiresReview', false));
});

test('dashboard guest empty and legitimate zero are different', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Guest::factory()->removed()->for($wedding)->create();
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('dashboard.guests.state', 'empty'));
    Guest::factory()->for($wedding)->create();
    $this->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('dashboard.guests.state', 'ready')
        ->where('dashboard.guests.data.totalGroups', 1)->where('dashboard.guests.data.pendingGroups', 1)
        ->where('dashboard.guests.data.confirmationPercent', 0)->where('dashboard.guests.data.requiresReview', false));
});

test('invalid reconfirmation reservation remains pending and does not count as attending', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $pending = Guest::factory()->awaitingReconfirmation()->for($wedding)->create(['reconfirmation_reserved_pax' => 2]);
    Rsvp::factory()->for($pending)->create(['pax_confirmed' => 2]);
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.guests.data.totalGroups', 1)->where('dashboard.guests.data.pendingGroups', 1)
        ->where('dashboard.guests.data.attendingPeople', 0)->where('dashboard.guests.data.requiresReview', false));
});

test('structurally invalid active responses are counted as review instead of pending', function (array $invalidResponse) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $guest = Guest::factory()->verified('+6281234567821')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create($invalidResponse);

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.guests.state', 'ready')->where('dashboard.guests.data.totalGroups', 1)
        ->where('dashboard.guests.data.pendingGroups', 0)->where('dashboard.guests.data.attendingGroups', 0)
        ->where('dashboard.guests.data.attendingPeople', 0)->where('dashboard.guests.data.requiresReview', true));
})->with([
    'missing confirmation' => [['confirmed_at' => null]],
    'unknown pax' => [['pax_confirmed' => null]],
    'excess pax' => [['pax_confirmed' => 6]],
    'invalid change count' => [['change_count' => 2]],
    'invalid status' => [['attendance_status' => 'invalid']],
]);

test('an expired reconfirmation reservation stays pending and contributes no confirmed pax', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta'));
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $guest = Guest::factory()->verified('+6281234567822')->awaitingReconfirmation()->for($wedding)->create([
        'reconfirmation_issued_at' => now()->subDays(2),
        'reconfirmation_expires_at' => now()->subDay(),
        'reconfirmation_reserved_pax' => 4,
    ]);
    Rsvp::factory()->for($guest)->create(['pax_confirmed' => 2]);

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.guests.data.totalGroups', 1)->where('dashboard.guests.data.pendingGroups', 1)
        ->where('dashboard.guests.data.attendingPeople', 0)->where('dashboard.guests.data.requiresReview', false));
});

test('storage guard rejects guest session routes while authorized aggregate stays private', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    Guest::factory()->for($wedding)->create();
    expect(config('session.driver'))->toBe('array');
    $environment = app()->environment();
    try {
        app()['env'] = 'local';
        $guarded = app(GuestRsvpWeb::class)->handle(Request::create('/guest-rsvp'), fn () => response('unexpected'));
        expect($guarded->getStatusCode())->toBe(503);
        $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.guests.state', 'ready')->where('dashboard.guests.data.totalGroups', 1));
    } finally {
        app()['env'] = $environment;
    }
});
