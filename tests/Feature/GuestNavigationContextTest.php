<?php

use App\Models\Guest;
use App\Models\User;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('authorized guest pages expose the same wedding navigation context', function (string $pageName, string $component, bool $member) {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $actor = $owner;
    if ($member) {
        $actor = User::factory()->create();
        WeddingMember::factory()->for($actor)->for($wedding)->create();
    }
    $base = '/weddings/'.$wedding->id;
    $path = match ($pageName) {
        'guests' => $base.'/guests',
        'rsvps' => $base.'/rsvps',
        'settings' => $base.'/rsvp-settings',
        'detail' => $base.'/guests/'.$guest->id,
    };

    $this->actingAs($actor)->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component($component)
        ->where('weddingId', (string) $wedding->id)
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.origin', 'wedding-dashboard')
        ->where('navigationContext.weddingId', (string) $wedding->id)
        ->where('navigationContext.dashboardTarget', $base)
        ->where('navigationContext.guestsTarget', $base.'/guests')
        ->where('navigationContext.rsvpsTarget', $base.'/rsvps')
        ->where('navigationContext.rsvpSettingsTarget', $base.'/rsvp-settings')
        ->where('navigationContext.planningCycleVersion', (string) $wedding->planning_cycle_version)
        ->where('permissions.manage', ! $member)
        ->where('permissions.capabilities.view', true));
})->with([
    'owner guest' => ['guests', 'project/guest/guest-manage', false],
    'owner rsvp' => ['rsvps', 'project/rsvp/rsvp-manage', false],
    'owner settings' => ['settings', 'project/rsvp/rsvp-setting', false],
    'owner detail' => ['detail', 'guests/show', false],
    'member guest' => ['guests', 'project/guest/guest-manage', true],
    'member rsvp' => ['rsvps', 'project/rsvp/rsvp-manage', true],
    'member settings' => ['settings', 'project/rsvp/rsvp-setting', true],
    'member detail' => ['detail', 'guests/show', true],
]);

test('guest navigation context remains available on an Inertia partial reload', function () {
    [$owner, $wedding] = guestRsvpContext();
    $base = '/weddings/'.$wedding->id;

    $initial = $this->actingAs($owner)->get($base.'/guests');
    $this->get($base.'/guests', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $initial->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'project/guest/guest-manage',
        'X-Inertia-Partial-Data' => 'guests',
    ])->assertOk()->assertJsonPath('props.navigationContext.weddingId', (string) $wedding->id)
        ->assertJsonPath('props.navigationContext.guestsTarget', $base.'/guests');
});

test('unauthorized actors and foreign guests do not receive wedding navigation', function () {
    [$owner, $wedding] = guestRsvpContext();
    [, $foreignWedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $foreignGuest = Guest::factory()->verified()->for($foreignWedding)->create();
    $member = User::factory()->create();
    $membership = WeddingMember::factory()->for($member)->for($wedding)->create();
    $paths = ["/weddings/{$wedding->id}/guests", "/weddings/{$wedding->id}/rsvps", "/weddings/{$wedding->id}/rsvp-settings", "/weddings/{$wedding->id}/guests/{$guest->id}"];

    $this->actingAs(User::factory()->create());
    foreach ($paths as $path) {
        $this->get($path)->assertForbidden()->assertDontSee('/weddings/'.$wedding->id.'/rsvp-settings');
    }
    $this->actingAs($member);
    $membership->delete();
    foreach ($paths as $path) {
        $this->get($path)->assertForbidden()->assertDontSee('/weddings/'.$wedding->id.'/rsvp-settings');
    }
    $this->actingAs($owner)->get('/weddings/'.$foreignWedding->id.'/guests')->assertForbidden()
        ->assertDontSee('/weddings/'.$foreignWedding->id.'/rsvp-settings');
    $this->get('/weddings/'.$wedding->id.'/guests/'.$foreignGuest->id)->assertNotFound()
        ->assertDontSee('/weddings/'.$wedding->id.'/rsvp-settings');
    $ineligible = User::factory()->unverified()->create();
    WeddingMember::factory()->for($ineligible)->for($wedding)->create();
    $this->actingAs($ineligible)->get($paths[0])->assertRedirect(route('verification.notice'))
        ->assertDontSee('/weddings/'.$wedding->id.'/rsvp-settings');
});
