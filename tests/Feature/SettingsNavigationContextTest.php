<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

test('settings GET preserves each selected wedding independently including partial responses', function () {
    $user = User::factory()->create();
    $a = Wedding::factory()->create();
    $b = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($a)->owner()->create();
    WeddingMember::factory()->for($user)->for($b)->create();
    foreach ([$a, $b, $a] as $wedding) {
        foreach (['profile.edit', 'security.edit', 'appearance.edit'] as $name) {
            $this->actingAs($user)->get(route($name, ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
                ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('navigationContext.state', 'ready')->where('navigationContext.weddingId', (string) $wedding->id)
                ->where('navigationContext.dashboardTarget', route('weddings.show', (string) $wedding->id, false))
                ->where('navigationContext.returnTarget', route('weddings.show', (string) $wedding->id, false)));
        }
    }
    $this->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $b->id]), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'settings/profile', 'X-Inertia-Partial-Data' => 'auth',
    ])->assertOk()->assertJsonPath('props.navigationContext.weddingId', (string) $b->id);
});

test('authorized controller provenance wins over contradictory hints after wedding checks', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    foreach (['weddings.show', 'invited-projects.show'] as $name) {
        $this->actingAs($user)->get(route($name, [$wedding, 'nav_origin' => 'account', 'nav_wedding' => 'invalid']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('project/dashboard')
            ->where('navigationContext.state', 'ready')->where('navigationContext.weddingId', (string) $wedding->id));
    }
    $this->get(route('invited-projects.index', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->where('navigationContext.origin', 'invited-projects')->where('navigationContext.weddingId', null)
        ->where('navigationContext.returnTarget', route('invited-projects.index', absolute: false)));
});

test('malformed raw navigation hints normalize to account without echoing input', function (string $query) {
    $this->actingAs(User::factory()->create())->get(route('profile.edit').'?'.$query)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext', [
            'state' => 'invalid', 'origin' => 'account', 'weddingId' => null,
            'dashboardTarget' => null, 'returnTarget' => null, 'checklistTarget' => null, 'fallbackTarget' => route('dashboard', absolute: false), 'planningCycleVersion' => null, 'guestsTarget' => null, 'rsvpsTarget' => null, 'rsvpSettingsTarget' => null, 'informationTarget' => null, 'eventsTarget' => null,
        ]));
})->with([
    'nav_origin=other', 'nav_wedding=1', 'nav_origin=wedding-dashboard', 'nav_origin=',
    'nav_origin=account&nav_wedding=1', 'nav_origin=account&nav_return=https%3A%2F%2Fevil.example',
    'nav_origin=account&nav_origin=invited-projects', 'nav_origin=account&nav%5Forigin=invited-projects',
    'nav_origin[]=account', 'nav_origin[a]=account', 'nav.origin=account', 'nav+origin=account',
    'nav_origin=%ZZ', 'nav%255Forigin=account', 'nav_origin=wedding-dashboard&nav_wedding=1&nav_wedding=2',
    'nav_origin=wedding-dashboard&nav_wedding=0', 'nav_origin=wedding-dashboard&nav_wedding=01',
    'nav_origin=wedding-dashboard&nav_wedding=-1', 'nav_origin=wedding-dashboard&nav_wedding=%2B1',
    'nav_origin=wedding-dashboard&nav_wedding=+1', 'nav_origin=wedding-dashboard&nav_wedding=1.5',
    'nav_origin=wedding-dashboard&nav_wedding=1e3', 'nav_origin=wedding-dashboard&nav_wedding=18446744073709551616',
]);

test('missing and explicit account contexts never infer an owned wedding', function (string $query) {
    $user = User::factory()->create();
    WeddingMember::factory()->for($user)->owner()->create();
    $this->actingAs($user)->get(route('profile.edit').$query)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'none')
            ->where('navigationContext.origin', 'account')->where('navigationContext.weddingId', null));
})->with(['', '?nav_origin=account', '?unrelated=allowed']);

test('inaccessible candidates never substitute an owned wedding', function (string $condition) {
    $user = User::factory()->create();
    WeddingMember::factory()->for($user)->owner()->create();
    $candidate = Wedding::factory()->create();
    if ($condition === 'revoked') {
        WeddingMember::factory()->for($user)->for($candidate)->create()->delete();
    }
    if ($condition === 'cancelled') {
        WeddingMember::factory()->for($user)->for($candidate)->create();
        $candidate->update(['status' => 'Cancelled']);
    }
    if ($condition === 'deleted') {
        WeddingMember::factory()->for($user)->for($candidate)->create();
        $candidate->delete();
    }
    $id = $condition === 'nonexistent' ? '18446744073709551614' : (string) $candidate->id;
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => $id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext', [
            'state' => 'unavailable', 'origin' => 'account', 'weddingId' => null,
            'dashboardTarget' => null, 'returnTarget' => null, 'checklistTarget' => null, 'fallbackTarget' => route('dashboard', absolute: false), 'planningCycleVersion' => null, 'guestsTarget' => null, 'rsvpsTarget' => null, 'rsvpSettingsTarget' => null, 'informationTarget' => null, 'eventsTarget' => null,
        ]));
    $this->get(route('weddings.show', $id))->assertStatus(in_array($condition, ['deleted', 'nonexistent'], true) ? 404 : 403);
})->with(['foreign', 'revoked', 'cancelled', 'deleted', 'nonexistent']);

test('owner readiness follows existing lifecycle without gating members', function (string $role, string $onboarding, string $status, string $state) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => $onboarding, 'status' => $status]);
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', $state)
        ->where('navigationContext.weddingId', $state === 'ready' ? (string) $wedding->id : null));
})->with([
    ['owner', 'incomplete', 'Planning', 'onboarding-required'], ['owner', 'unknown', 'Planning', 'integrity-review'],
    ['owner', 'completed', 'Cancelled', 'ready'], ['member', 'incomplete', 'Planning', 'ready'],
]);

test('navigation preserves IDs beyond the JavaScript safe integer boundary', function (string $id) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['id' => $id]);
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->actingAs($user)->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => $id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.weddingId', $id)
        ->where('navigationContext.dashboardTarget', route('weddings.show', $id, false)));
})->with(['9007199254740991', '9007199254740992']);

test('context cannot leak across account switching and invited origin has no wedding', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($first)->for($wedding)->create();
    $url = route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]);
    $this->actingAs($first)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'ready'));
    $this->actingAs($second)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'unavailable'));
    $this->get(route('profile.edit', ['nav_origin' => 'invited-projects']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.origin', 'invited-projects')->where('navigationContext.weddingId', null));
    $this->get('/settings?nav_origin=invited-projects')->assertRedirect('/settings/profile');
});

test('partial dashboard responses receive post-authorization provenance and settings cannot read body hints', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->actingAs($user)->get(route('weddings.show', $wedding))->assertOk();
    $this->get(route('weddings.show', [$wedding, 'nav_origin' => 'account']), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'project/dashboard', 'X-Inertia-Partial-Data' => 'auth',
    ])->assertOk()->assertJsonPath('props.navigationContext.weddingId', (string) $wedding->id);
    $this->call('GET', route('profile.edit'), server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
        'nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'none'));
});

test('fresh settings GET removes revoked navigation and does not consume authentication handoff', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    $url = route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id]);
    $handoff = ['entry' => 'member', 'user_id' => $user->id];
    $this->actingAs($user)->withSession(['authentication_entry.handoff' => $handoff])
        ->get($url)->assertOk()->assertSessionHas('authentication_entry.handoff', $handoff)
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'ready'));
    $membership->delete();
    $this->get($url)->assertOk()->assertSessionHas('authentication_entry.handoff', $handoff)
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'unavailable')->where('navigationContext.weddingId', null));
});

test('canonical unsigned boundary hints remain structurally valid without coercion', function (string $id) {
    $this->actingAs(User::factory()->create())->get(route('profile.edit', ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => $id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('navigationContext.state', 'unavailable')->where('navigationContext.weddingId', null));
})->with(['9223372036854775808', '18446744073709551615']);
