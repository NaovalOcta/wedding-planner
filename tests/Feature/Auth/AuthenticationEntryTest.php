<?php

use App\Actions\Auth\AuthenticationEntryContext;
use App\Enums\AuthenticationEntry;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

test('manual entry authenticates through Fortify and stores a bound handoff', function (string $route, AuthenticationEntry $entry) {
    $user = User::factory()->create();

    $this->get(route($route))->assertOk()
        ->assertSessionHas('authentication_entry.pending.entry', $entry->value);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('authentication_entry.handoff.user_id', $user->id)
        ->assertSessionHas('authentication_entry.handoff.entry', $entry->value);

    $this->assertAuthenticatedAs($user);
    expect(app(AuthenticationEntryContext::class)->peek(app('request'), $user))->toBe($entry);
    if ($entry === AuthenticationEntry::Member) {
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionMissing('authentication_entry.handoff');
        $this->get(route('invited-projects.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    } else {
        $this->get(route('dashboard'))->assertOk()
            ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
        expect(app(AuthenticationEntryContext::class)->consume(app('request'), $user))->toBe($entry);
    }
    expect(app(AuthenticationEntryContext::class)->consume(app('request'), $user))->toBeNull();
})->with([
    'owner' => ['login.owner', AuthenticationEntry::Owner],
    'member' => ['login.member', AuthenticationEntry::Member],
]);

test('invalid credentials retain pending entry for retry without handoff', function (string $route, AuthenticationEntry $entry) {
    $user = User::factory()->create();
    $this->get(route($route))->assertOk();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHas('authentication_entry.pending.entry', $entry->value)
        ->assertSessionMissing('authentication_entry.handoff');

    $this->assertGuest();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.handoff.entry', $entry->value);
})->with([
    'owner' => ['login.owner', AuthenticationEntry::Owner],
    'member' => ['login.member', AuthenticationEntry::Member],
]);

test('verification promotes only the matching authenticated entry', function (string $route, AuthenticationEntry $entry) {
    $user = User::factory()->unverified()->create();
    $this->get(route($route))->assertOk();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id)
        ->assertSessionMissing('authentication_entry.handoff');

    $this->assertAuthenticatedAs($user);
    $this->get(route('verification.notice'))->assertOk()
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id);

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->get($url)->assertRedirect(route('dashboard').'?verified=1')
        ->assertSessionHas('authentication_entry.handoff.entry', $entry->value)
        ->assertSessionMissing('authentication_entry.pending');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    if ($entry === AuthenticationEntry::Member) {
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionMissing('authentication_entry.handoff');
        $this->get(route('dashboard'))->assertOk();
    }
})->with([
    'owner' => ['login.owner', AuthenticationEntry::Owner],
    'member' => ['login.member', AuthenticationEntry::Member],
]);

test('selecting another entry replaces pending', function () {
    $this->get(route('login.owner'));
    $this->get(route('login.member'))->assertSessionHas('authentication_entry.pending.entry', 'member');
    $this->get(route('login.owner'))->assertSessionHas('authentication_entry.pending.entry', 'owner');
    $this->get(route('login'))->assertSessionMissing('authentication_entry.pending');
});

test('selecting a new entry clears an existing handoff in the lifecycle service', function () {
    $user = User::factory()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');

    $request = app('request');
    app(AuthenticationEntryContext::class)->select($request, AuthenticationEntry::Member);

    expect($request->session()->has('authentication_entry.handoff'))->toBeFalse();
    expect($request->session()->get('authentication_entry.pending'))->toBe([
        'entry' => 'member',
        'user_id' => null,
    ]);
});

test('the same account can enter through Owner then Member without another user', function () {
    $user = User::factory()->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    $this->post(route('logout'));
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

test('logout invalidates pending entry from an unverified session', function () {
    $user = User::factory()->unverified()->create();
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id);

    $this->post(route('logout'))->assertSessionMissing('authentication_entry.pending');
    $this->assertGuest();
});

test('deactivated account retains entry until reactivation', function () {
    $user = User::factory()->deactivatedAt()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('account.reactivate.show'))
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id)
        ->assertSessionMissing('authentication_entry.handoff');

    $this->post(route('account.reactivate.store'))->assertRedirect(route('dashboard'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
});

test('reactivated unverified account waits for verification before handoff', function () {
    $user = User::factory()->unverified()->deactivatedAt()->create();
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('account.reactivate.show'))
        ->assertSessionMissing('authentication_entry.handoff');

    $this->post(route('account.reactivate.store'))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id)
        ->assertSessionMissing('authentication_entry.handoff');

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    Auth::forgetGuards();
    $this->get($url)->assertSessionHas('authentication_entry.handoff.entry', 'member');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
        ->assertSessionMissing('authentication_entry.handoff');
    $this->get(route('dashboard'))->assertOk();
});

test('handoff rejects another authenticated identity', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(app(AuthenticationEntryContext::class)->consume(app('request'), $other))->toBeNull();
    expect(app(AuthenticationEntryContext::class)->peek(app('request'), $user))->toBeNull();
});

test('manual entries do not change an existing wedding membership', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('logout'));
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(WeddingMember::query()->count())->toBe(1);
    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id,
        'user_id' => $user->id,
        'wedding_id' => $wedding->id,
        'role' => 'owner',
    ]);
});

test('generic registration clears an unbound entry', function () {
    $this->get(route('login.member'));
    $this->get(route('register'))->assertSessionMissing('authentication_entry.pending');
});

test('verification without an entry preserves the JSON response', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->getJson($url)->assertNoContent();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    expect(app(AuthenticationEntryContext::class)->peek(app('request'), $user))->toBeNull();
});

test('verification redirects to an intended URL and promotes the pending entry', function () {
    $user = User::factory()->unverified()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'));

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->withSession(['url.intended' => route('home')])->get($url)
        ->assertRedirect(route('home'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
});

test('pending identity mismatch cannot create handoff', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->get(route('login.member'));
    $this->withSession(['authentication_entry.pending.user_id' => $other->id]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionMissing('authentication_entry.pending')
        ->assertSessionMissing('authentication_entry.handoff');
});

test('Google login produces Owner handoff for an existing identity', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route('auth.google.redirect'))->assertRedirect();
    $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
});

test('Google login with an unverified local identity waits for verification', function () {
    $user = User::factory()->unverified()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route('auth.google.redirect'));
    $this->get(route('auth.google.callback'))->assertRedirect(route('verification.notice'))
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id)
        ->assertSessionMissing('authentication_entry.handoff');

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);
    $this->get($url)->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    $this->assertAuthenticatedAs($user);
});

test('failed Google callback clears pending without handoff', function () {
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andThrow(new RuntimeException('OAuth failed'));
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route('auth.google.redirect'));
    $this->get(route('auth.google.callback'))->assertRedirect(route('login'))
        ->assertSessionMissing('authentication_entry.pending')
        ->assertSessionMissing('authentication_entry.handoff');
    $this->assertGuest();
});

test('sensitive Google reauthentication does not create Owner handoff', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->actingAs($user)->get(route('auth.google.sensitive.redirect'));
    $this->get(route('auth.google.callback'))->assertRedirect(route('account.reactivate.show'))
        ->assertSessionMissing('authentication_entry.handoff');
});

test('sensitive Google identity mismatch clears stale entry without Owner handoff', function () {
    $user = User::factory()->create();
    $other = User::factory()->withGoogleIdentity()->create();
    $identity = $other->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $other->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->actingAs($user)->withSession(['authentication_entry.pending' => [
        'entry' => 'member',
        'user_id' => $user->id,
    ]])->get(route('auth.google.sensitive.redirect'))
        ->assertSessionHas('authentication_entry.pending.entry', 'member');

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('account.reactivate.show'))
        ->assertSessionHasErrors('account')
        ->assertSessionMissing('authentication_entry.pending')
        ->assertSessionMissing('authentication_entry.handoff');

    $this->assertAuthenticatedAs($user);
});
