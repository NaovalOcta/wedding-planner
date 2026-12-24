<?php

use App\Actions\Weddings\UpdateWedding;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('wedding information presents the page to owners with edit rights and members read-only', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_date' => '2027-01-01',
        'wedding_end_date' => '2027-01-02',
        'description' => null,
        'initial_guest_count' => 0,
    ]);
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    $before = $wedding->fresh()->getAttributes();

    $this->actingAs($user)->get(route('weddings.information.show', $wedding))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('weddings/information', true)
            ->has('wedding', 11)
            ->where('wedding.id', (string) $wedding->id)
            ->where('wedding.wedding_name', $wedding->wedding_name)
            ->where('wedding.bride_name', $wedding->bride_name)
            ->where('wedding.groom_name', $wedding->groom_name)
            ->where('wedding.wedding_date', '2027-01-01')
            ->where('wedding.wedding_end_date', '2027-01-02')
            ->where('wedding.venue', $wedding->venue)
            ->where('wedding.city', $wedding->city)
            ->where('wedding.address', $wedding->address)
            ->where('wedding.description', null)
            ->where('wedding.initial_guest_count', 0)
            ->where('permissions.update', $role === 'owner')
            ->where('canReset', false)
            ->where('resetTarget', null));

    expect($wedding->fresh()->getAttributes())->toBe($before);
})->with(['owner', 'member']);

test('wedding information denies outsiders even when they own another wedding', function () {
    $outsider = User::factory()->create();
    WeddingMember::factory()->owner()->for($outsider)->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($outsider)->get(route('weddings.information.show', $wedding))->assertForbidden();
});

test('wedding information redirects the owner of an incomplete wedding to re-onboarding and denies members', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))
        ->assertRedirect(route('weddings.onboarding.edit', $wedding));
    $this->actingAs($member)->get(route('weddings.information.show', $wedding))->assertForbidden();
});

test('wedding information on a cancelled wedding is read-only for the owner and denied to members', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->where('permissions.update', false));
    $this->actingAs($member)->get(route('weddings.information.show', $wedding))->assertForbidden();
});

test('wedding information requires authentication and verification and hides deleted roots', function () {
    $wedding = Wedding::factory()->create();

    $this->get(route('weddings.information.show', $wedding))->assertRedirect(route('login.owner'));
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('weddings.information.show', $wedding))->assertRedirect(route('verification.notice'));

    $owner = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $wedding->delete();
    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))->assertNotFound();
});

test('a normal update rejects the initial estimate key, including when sent as null', function (mixed $estimate) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['initial_guest_count' => 42]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Current name',
        'bride_name' => $wedding->bride_name,
        'groom_name' => $wedding->groom_name,
        'wedding_date' => $wedding->wedding_date->format('Y-m-d'),
        'wedding_end_date' => $wedding->wedding_end_date->format('Y-m-d'),
        'venue' => $wedding->venue,
        'address' => $wedding->address,
        'city' => $wedding->city,
        'expected_cycle' => '1',
        'initial_guest_count' => $estimate,
    ])->assertSessionHasErrors('initial_guest_count');

    expect($wedding->fresh()->initial_guest_count)->toBe(42);
})->with(['null', 0, 25, '12']);

test('a normal update without the estimate key leaves it unchanged', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['initial_guest_count' => 42]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Current name',
        'bride_name' => $wedding->bride_name,
        'groom_name' => $wedding->groom_name,
        'wedding_date' => $wedding->wedding_date->format('Y-m-d'),
        'wedding_end_date' => $wedding->wedding_end_date->format('Y-m-d'),
        'venue' => $wedding->venue,
        'address' => $wedding->address,
        'expected_cycle' => '1',
        'city' => $wedding->city,
    ])->assertRedirect();

    expect($wedding->fresh()->initial_guest_count)->toBe(42)
        ->and($wedding->fresh()->wedding_name)->toBe('Current name');
});

test('the update action refuses the estimate key at the domain boundary even when null', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['initial_guest_count' => 42]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    expect(fn () => app(UpdateWedding::class)->handle($owner, $wedding, [
        'wedding_name' => 'Current name', 'bride_name' => 'Bride', 'groom_name' => 'Groom',
        'wedding_date' => '2030-10-01', 'wedding_end_date' => '2030-10-02', 'venue' => 'Venue',
        'address' => 'Address', 'city' => 'Jakarta', 'expected_cycle' => '1',
        'initial_guest_count' => null,
    ]))->toThrow(ValidationException::class);

    expect($wedding->fresh()->initial_guest_count)->toBe(42);
});

test('a normal update cannot mutate cycle, lifecycle or credentials and rejects non-chronological dates', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_date' => '2030-10-01',
        'wedding_end_date' => '2030-10-02',
        'initial_guest_count' => 42,
        'onboarding_status' => 'completed',
        'planning_cycle_version' => '1',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Rejected Dates',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-10-02',
        'wedding_end_date' => '2030-10-01',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Jakarta',
        'expected_cycle' => '1',
    ]);
    $response->assertSessionHasErrors('wedding_end_date');
    expect($wedding->fresh()->wedding_name)->not->toBe('Rejected Dates');

    // Crafted cycle/lifecycle/credential fields are ignored, never persisted.
    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Current name',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-10-01',
        'wedding_end_date' => '2030-10-02',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Jakarta',
        'expected_cycle' => '1',
        'planning_cycle_version' => '9',
        'onboarding_status' => 'incomplete',
        'status' => 'Cancelled',
        'guest_invitation_generation' => 99,
        'rsvp_max_pax' => 5,
        'rsvp_capacity_enabled' => false,
    ])->assertRedirect();

    $fresh = $wedding->fresh();
    expect($fresh->planning_cycle_version)->toBe('1')
        ->and($fresh->onboarding_status)->toBe('completed')
        ->and($fresh->status)->toBe('Planning')
        ->and($fresh->guest_invitation_generation)->not->toBe(99)
        ->and($fresh->rsvp_max_pax)->toBe(2);
});

test('date-only updates round trip without timezone shifting the calendar day', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2030-02-28', 'wedding_end_date' => '2030-03-01']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Dates',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-02-28',
        'wedding_end_date' => '2030-03-01',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Jakarta',
        'expected_cycle' => '1',
    ])->assertRedirect();

    expect($wedding->fresh()->wedding_date->format('Y-m-d'))->toBe('2030-02-28')
        ->and($wedding->fresh()->wedding_end_date->format('Y-m-d'))->toBe('2030-03-01');
});

test('the ready navigation context points at the wedding information page with the exact id', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'ready')
            ->where('navigationContext.informationTarget', route('weddings.information.show', $wedding, absolute: false))
            ->where('navigationContext.weddingId', (string) $wedding->id));
});

test('an Inertia stale-cycle update from Information is redirected with cycle feedback and mutates nothing', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_name' => 'Keep Me', 'initial_guest_count' => 42]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $referer = route('weddings.show', $wedding).'/information';

    $response = $this->actingAs($owner)
        ->withHeaders(['X-Inertia' => 'true', 'referer' => $referer])
        ->patch(route('weddings.update', $wedding), [
            'wedding_name' => 'Stale Overwrite',
            'bride_name' => 'Bride',
            'groom_name' => 'Groom',
            'wedding_date' => '2030-10-01',
            'wedding_end_date' => '2030-10-02',
            'venue' => 'Venue',
            'address' => 'Address',
            'city' => 'Jakarta',
            'expected_cycle' => '2',
        ]);

    $response->assertStatus(303)->assertRedirect($referer);
    expect($wedding->fresh()->wedding_name)->toBe('Keep Me');
});

test('Settings Information returns to its canonical same Wedding for saved invalid and stale submissions', function (string $name, string $cycle, ?string $error) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_name' => 'Original Wedding']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.update', ['wedding' => $wedding, 'settings_context' => 'wedding-information']), [
            'wedding_name' => $name,
            'bride_name' => 'Bride',
            'groom_name' => 'Groom',
            'wedding_date' => '2030-10-01',
            'wedding_end_date' => '2030-10-02',
            'venue' => 'Venue',
            'address' => 'Address',
            'city' => 'Jakarta',
            'expected_cycle' => $cycle,
        ])
        ->assertStatus(303)
        ->assertRedirect(route('weddings.information.show', $wedding));

    if ($error !== null) {
        $response->assertSessionHasErrors($error);
    }
    expect($wedding->fresh()->wedding_name)->toBe($error === null ? $name : 'Original Wedding');
})->with([['New Wedding', '1', null], ['', '1', 'wedding_name'], ['New Wedding', '2', 'expected_cycle']]);

test('an Inertia stale-cycle completion from onboarding is redirected with cycle feedback and mutates nothing', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete', 'wedding_name' => 'Keep Me']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $referer = route('weddings.show', $wedding).'/onboarding';

    $response = $this->actingAs($owner)
        ->withHeaders(['X-Inertia' => 'true', 'referer' => $referer])
        ->post(route('weddings.onboarding.complete', $wedding), [
            'wedding_name' => 'Stale Overwrite',
            'bride_name' => 'Bride',
            'groom_name' => 'Groom',
            'wedding_date' => '2030-04-05',
            'wedding_end_date' => '2030-04-06',
            'venue' => 'Venue',
            'address' => 'Address',
            'city' => 'Jakarta',
            'expected_cycle' => '2',
        ]);

    $response->assertStatus(303)->assertRedirect($referer);
    expect($wedding->fresh()->wedding_name)->toBe('Keep Me')
        ->and($wedding->fresh()->onboarding_status)->toBe('incomplete');
});

test('a stale expected cycle rejects the normal update with no mutation at all', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_name' => 'Keep Me', 'initial_guest_count' => 42]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Stale Overwrite',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-10-01',
        'wedding_end_date' => '2030-10-02',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Jakarta',
        'expected_cycle' => '2',
    ])->assertStatus(409);

    $this->actingAs($owner)->patch(route('weddings.update', $wedding), [
        'wedding_name' => 'Stale Overwrite',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-10-01',
        'wedding_end_date' => '2030-10-02',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Jakarta',
        'expected_cycle' => '1',
    ])->assertRedirect();

    expect($wedding->fresh()->wedding_name)->toBe('Stale Overwrite');
});
