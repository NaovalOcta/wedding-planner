<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('invitedWeddings'));
});

test('member dashboard preserves a valid owner handoff', function () {
    $user = User::factory()->create();
    $handoff = ['entry' => 'owner', 'user_id' => $user->id];

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => $handoff])
        ->get(route('dashboard'))->assertOk()
        ->assertSessionHas('authentication_entry.handoff', $handoff)
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('invitedWeddings'));
});

test('dashboard rejects a member handoff bound to another identity', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => ['entry' => 'member', 'user_id' => $other->id]])
        ->get(route('dashboard'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
});
