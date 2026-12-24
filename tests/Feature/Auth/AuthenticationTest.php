<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('default login redirects to the owner entry', function () {
    $this->get('/')->assertRedirect(route('login.owner'));
    $this->get(route('login'))->assertRedirect(route('login.owner'));
    $this->get(route('login.owner'))->assertOk()->assertSessionHas('authentication_entry.pending.entry', 'owner');
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('login.owner'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('entry login requires a password and never uses an invitation as a credential', function (string $route) {
    $user = User::factory()->create();
    $this->get(route($route));
    $this->post(route('login.store'), ['email' => $user->email, 'invitation_code' => 'invitation'])
        ->assertSessionHasErrors('password')->assertSessionMissing('authentication_entry.handoff');
    $this->assertGuest();
})->with(['login.owner', 'login.member']);

test('entry login remembers the user only when requested', function (string $route, bool $remember) {
    $user = User::factory()->create();
    $this->get(route($route));
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => $remember]);
    $response->assertRedirect(route($route === 'login.owner' ? 'weddings.onboarding.create' : 'dashboard'));
    $this->assertAuthenticatedAs($user);
    $cookie = auth()->getRecallerName();
    if ($remember) {
        $response->assertCookie($cookie);
    } else {
        $response->assertCookieMissing($cookie);
    }
})->with(['owner remembered' => ['login.owner', true], 'owner session' => ['login.owner', false], 'member remembered' => ['login.member', true], 'member session' => ['login.member', false]]);

test('logout invalidates entry and transient OAuth state and renews CSRF before guest refresh', function () {
    $user = User::factory()->create();
    $this->get(route('login.member'));
    $csrfToken = session()->token();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->withSession([
        'google_auth_intent' => 'sensitive', 'google_sensitive_pending_user_id' => $user->id,
        'google_sensitive_confirmation_user_id' => $user->id, 'state' => 'transient-state',
    ])->post(route('logout'))->assertRedirect(route('login.owner'))->assertSessionMissing([
        'authentication_entry.pending', 'authentication_entry.handoff', 'google_auth_intent',
        'google_sensitive_pending_user_id', 'google_sensitive_confirmation_user_id', 'state',
    ]);
    expect(session()->token() !== $csrfToken)->toBeTrue();
    $this->assertGuest();
    $this->get(route('dashboard'))->assertRedirect(route('login.owner'));
    $this->get(route('login.owner'))->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    $this->get(route('login.member'))->assertSessionHas('authentication_entry.pending.entry', 'member');
});
