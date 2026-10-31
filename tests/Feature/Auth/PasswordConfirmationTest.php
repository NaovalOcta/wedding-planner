<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('confirm password screen can be rendered', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('auth/confirm-password'),
    );
});

test('password confirmation requires authentication', function () {
    $response = $this->get(route('password.confirm'));

    $response->assertRedirect(route('login.owner'));
});

test('valid password confirmation returns to the intended security page', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['url.intended' => route('security.edit')])
        ->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('auth.password_confirmed_at');
});

test('incorrect password does not confirm access to security', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => 'incorrect-password'])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');
});
