<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('member authentication keeps its dashboard destination and handoff', function () {
    $user = User::factory()->create();
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'))->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $this->get(route('dashboard'))->assertOk()->assertSessionHas('authentication_entry.handoff.entry', 'member');
});
