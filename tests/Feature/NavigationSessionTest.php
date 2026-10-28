<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('legacy and invalid navigation render recovery without wedding data', function (string $kind) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $state = match ($kind) {
        'missing' => null,
        'malformed' => 'owner',
        'invalid' => ['entry' => 'admin', 'user_id' => $user->id],
        'foreign' => ['entry' => 'owner', 'user_id' => User::factory()->create()->id],
        'conflict' => ['entry' => 'member', 'user_id' => $user->id],
    };
    $session = ['authentication_entry.navigation' => $state];
    if ($kind === 'conflict') {
        $session['authentication_entry.handoff'] = ['entry' => 'owner', 'user_id' => $user->id];
    }

    $this->actingAs($user)->withSession($session)->get(route('dashboard'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->where('navigationRecovery', true)->where('auth.navigationEntry', null)
        ->missing('accessibleWeddings')->missing('invitedWeddings')->missing('wedding'));
    $this->assertDatabaseCount('weddings', 1);
    $this->assertDatabaseCount('wedding_members', 1);
})->with(['missing', 'malformed', 'invalid', 'foreign', 'conflict']);

test('authenticated entry persists through consumption settings and dashboard', function (string $entry, string $readiness) {
    $user = User::factory()->create();
    $owned = null;
    if ($readiness !== 'none') {
        $owned = Wedding::factory()->create(['onboarding_status' => $readiness]);
        WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    }
    $invited = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($invited)->create();
    $destination = $entry === 'member' ? route('invited-projects.index') : match ($readiness) {
        'none' => route('weddings.onboarding.create'),
        'incomplete' => route('weddings.onboarding.edit', $owned),
        default => route('weddings.show', $owned),
    };
    $this->get(route('login.'.$entry));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.navigation', ['entry' => $entry, 'user_id' => $user->id]);
    $this->get($destination)->assertOk()->assertSessionMissing('authentication_entry.handoff');
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.navigationEntry', $entry));
    $this->get(route('dashboard'))->assertRedirect($destination);
    $this->get($destination)->assertOk();
    $this->assertDatabaseCount('weddings', $readiness === 'none' ? 1 : 2);
})->with([
    ['owner', 'none'], ['owner', 'incomplete'], ['owner', 'completed'],
    ['member', 'none'], ['member', 'incomplete'], ['member', 'completed'],
]);

test('recovery logout clears context and failed authentication cannot establish navigation', function (string $entry) {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['authentication_entry.navigation' => ['entry' => 'invalid', 'user_id' => $user->id]])
        ->get(route('dashboard'))->assertOk();
    $this->post(route('logout'))->assertRedirect(route('login'))
        ->assertSessionMissing('authentication_entry');
    $this->assertGuest();
    $this->get(route('login'))->assertRedirect(route('login.owner'));
    $this->get(route('login.'.$entry));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email')->assertSessionMissing('authentication_entry.navigation');
    $this->assertGuest();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.navigation.entry', $entry);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseCount('weddings', 0);
})->with(['owner', 'member']);

test('a direct authorized consumer rejects conflicting navigation without changing permission', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    $this->actingAs($user)->withSession([
        'authentication_entry.handoff' => ['entry' => 'owner', 'user_id' => $user->id],
        'authentication_entry.navigation' => ['entry' => 'member', 'user_id' => $user->id],
    ])->get(route('weddings.show', $wedding))->assertOk()
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionMissing('authentication_entry.navigation');
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('navigationRecovery', true)->missing('accessibleWeddings'));
});

test('an unverified account keeps its bound pending entry when stale navigation is rejected', function () {
    $user = User::factory()->unverified()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'));

    $this->withSession(['authentication_entry.navigation' => ['entry' => 'member', 'user_id' => $user->id]])
        ->get(route('verification.notice'))->assertOk()
        ->assertSessionHas('authentication_entry.pending', ['entry' => 'owner', 'user_id' => $user->id])
        ->assertSessionMissing('authentication_entry.navigation');
});
