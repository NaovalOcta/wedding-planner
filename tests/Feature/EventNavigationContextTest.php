<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('eligible owner receives the events navigation target from the seeded wedding path', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->actingAs($user)->get(route('weddings.show', $wedding))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
});

test('eligible member receives the events navigation target from the seeded wedding path', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();

    $this->actingAs($user)->get(route('weddings.show', $wedding))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
});

test('legacy cancelled owner keeps the read-only events target while member does not', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->for($owner)->for($wedding)->owner()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.show', $wedding))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
    $this->actingAs($member)->get(route('weddings.show', $wedding))
        ->assertStatus(403);
});

test('events target is absent for incomplete, trashed and outsider contexts', function () {
    $user = User::factory()->create();
    $incomplete = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    WeddingMember::factory()->for($user)->for($incomplete)->owner()->create();
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $incomplete->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'onboarding-required')
        ->where('navigationContext.eventsTarget', null));

    $trashed = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($trashed)->create();
    $trashed->delete();
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $trashed->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'unavailable')
        ->where('navigationContext.eventsTarget', null));

    $foreign = Wedding::factory()->create();
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $foreign->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'unavailable')
        ->where('navigationContext.eventsTarget', null));
});

test('events target is issued through the settings hints path with owner and member eligibility', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    $membership->update(['role' => $role]);

    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
})->with(['owner', 'member']);

test('legacy cancelled owner hints path receives the read-only events target', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
});

test('account and invited contexts never carry an events target', function () {
    $user = User::factory()->create();
    WeddingMember::factory()->for($user)->owner()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.eventsTarget', null));
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'invited-projects']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.eventsTarget', null));
});

test('existing navigation targets are preserved alongside the additive events target', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->actingAs($user)->get(route('weddings.show', $wedding))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.dashboardTarget', route('weddings.show', $wedding->id, false))
        ->where('navigationContext.checklistTarget', route('weddings.checklists.index', $wedding->id, false))
        ->where('navigationContext.guestsTarget', route('weddings.guests.index', $wedding->id, false))
        ->where('navigationContext.rsvpsTarget', route('weddings.rsvps.index', $wedding->id, false))
        ->where('navigationContext.rsvpSettingsTarget', route('weddings.rsvp-settings.show', $wedding->id, false))
        ->where('navigationContext.informationTarget', route('weddings.information.show', $wedding->id, false))
        ->where('navigationContext.eventsTarget', route('weddings.events.index', $wedding->id, false)));
});

test('legacy cancelled member hints path fails closed without an events target', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->for($user)->for($wedding)->create();

    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'unavailable')
        ->where('navigationContext.eventsTarget', null));
});
