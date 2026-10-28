<?php

use App\Actions\Auth\AuthenticationEntryContext;
use App\Actions\Auth\DetermineAuthenticatedDestination;
use App\Enums\AuthenticationEntry;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

test('generic login redirects to the canonical owner entry before rendering the form', function () {
    $response = $this->get(route('login'))->assertRedirect(route('login.owner'));

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertSessionHas('authentication_entry.pending', ['entry' => 'owner', 'user_id' => null])
        ->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('authenticationEntry', 'owner'));
    $this->assertGuest();
    $this->assertDatabaseCount('weddings', 0);
    $this->assertDatabaseCount('wedding_members', 0);
});

test('logout followed by canonical login restores owner navigation without another entry selection', function (string $readiness) {
    $user = User::factory()->create();
    $wedding = null;
    if ($readiness !== 'none') {
        $wedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
        WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    }
    $destination = match ($readiness) {
        'none' => route('weddings.onboarding.create'),
        'incomplete' => route('weddings.onboarding.edit', $wedding),
        default => route('weddings.show', $wedding),
    };
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect($destination);
    $logout = $this->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();
    $login = $this->get($logout->headers->get('Location'))->assertRedirect(route('login.owner'));
    $this->get($login->headers->get('Location'))->assertOk()
        ->assertSessionHas('authentication_entry.pending', ['entry' => 'owner', 'user_id' => null]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect($destination)
        ->assertSessionHas('authentication_entry.navigation', ['entry' => 'owner', 'user_id' => $user->id]);
    Auth::forgetGuards();
    $this->get($destination)->assertOk()->assertSessionMissing('authentication_entry.handoff')
        ->assertInertia(fn (Assert $page) => $page->where('auth.navigationEntry', 'owner'));
    $this->get(route('dashboard'))->assertRedirect($destination);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseCount('weddings', $wedding === null ? 0 : 1);
    $this->assertDatabaseCount('wedding_members', $wedding === null ? 0 : 1);
})->with(['none', 'incomplete', 'completed']);

test('canonical login redirect preserves the account status message for the owner form', function () {
    $response = $this->withSession([
        'status' => 'Your password has been reset.',
        '_flash' => ['old' => ['status'], 'new' => []],
    ])->get(route('login'))->assertRedirect(route('login.owner'));

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('status', 'Your password has been reset.')
            ->where('authenticationEntry', 'owner'));
});

test('manual entry authenticates through Fortify with contextual navigation', function (string $route, AuthenticationEntry $entry) {
    $user = User::factory()->create();
    $this->get(route($route))->assertOk()->assertSessionHas('authentication_entry.pending.entry', $entry->value);
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    if ($entry === AuthenticationEntry::Owner) {
        $response->assertRedirect(route('weddings.onboarding.create'))->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    } else {
        $response->assertRedirect(route('dashboard'))->assertSessionHas('authentication_entry.handoff.user_id', $user->id);
        expect(app(AuthenticationEntryContext::class)->peek(app('request'), $user))->toBe($entry);
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionHas('authentication_entry.handoff.entry', 'member');
        $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
        $this->get(route('invited-projects.index'))->assertOk();
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'));
    }
    $this->assertAuthenticatedAs($user);
    expect(app(AuthenticationEntryContext::class)->peek(app('request'), $user))->toBe($entry === AuthenticationEntry::Owner ? $entry : null);
    expect(app(AuthenticationEntryContext::class)->consume(app('request'), $user))->toBe($entry === AuthenticationEntry::Owner ? $entry : null);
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
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    if ($entry === AuthenticationEntry::Owner) {
        $response->assertRedirect(route('weddings.onboarding.create'));
        expect(app('request')->session()->get('authentication_entry.handoff.entry'))->toBe('owner');
    } else {
        $response->assertRedirect(route('dashboard'));
        expect(app('request')->session()->get('authentication_entry.handoff.entry'))->toBe('member');
    }
    $this->assertAuthenticatedAs($user);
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

    $response = $this->get($url)->assertSessionMissing('authentication_entry.pending');
    if ($entry === AuthenticationEntry::Owner) {
        $response->assertRedirect(route('weddings.onboarding.create').'?verified=1')->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    } else {
        $response->assertRedirect(route('dashboard').'?verified=1')->assertSessionHas('authentication_entry.handoff.entry', 'member');
    }

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    if ($entry === AuthenticationEntry::Member) {
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionHas('authentication_entry.handoff.entry', 'member');
        $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'));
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
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');

    $request = app('request');
    app(AuthenticationEntryContext::class)->select($request, AuthenticationEntry::Owner);

    expect($request->session()->has('authentication_entry.handoff'))->toBeFalse();
    expect($request->session()->get('authentication_entry.pending'))->toBe([
        'entry' => 'owner',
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

    $this->post(route('account.reactivate.store'))->assertRedirect(route('weddings.onboarding.create'))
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
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'));
});

test('handoff rejects another authenticated identity', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->get(route('login.member'));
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

test('registration preserves the selected unbound entry', function (string $route, string $entry) {
    $this->get(route($route));
    $this->get(route('register'))->assertSessionHas('authentication_entry.pending.entry', $entry)
        ->assertInertia(fn (Assert $page) => $page->component('auth/register')
            ->where('authenticationEntry', $entry)->where('passwordRules', fn ($rules) => is_string($rules) && $rules !== ''));
})->with(['owner' => ['login.owner', 'owner'], 'member' => ['login.member', 'member']]);

test('canonical entry renders its existing page and guest props', function (string $route, string $component, string $entry) {
    $this->get(route($route))->assertInertia(fn (Assert $page) => $page->component($component)
        ->where('authenticationEntry', $entry)->where('auth.user', null)
        ->where('canResetPassword', true)->where('status', null));
})->with(['owner' => ['login.owner', 'auth/login', 'owner'], 'member' => ['login.member', 'auth/member-login', 'member']]);

test('legacy member navigation reaches canonical entry', function () {
    $this->get('/member-login')->assertRedirect(route('login.member'));
});

test('registration without a selected entry does not fabricate context', function () {
    $this->get(route('register'))->assertInertia(fn (Assert $page) => $page->where('authenticationEntry', null))
        ->assertSessionMissing('authentication_entry.pending')->assertSessionMissing('authentication_entry.handoff');
});

test('registration discards invalid or previously bound guest context', function (array $state) {
    $this->withSession(['authentication_entry.pending' => $state])->get(route('register'))
        ->assertSessionMissing('authentication_entry.pending')->assertSessionMissing('authentication_entry.handoff');
})->with(['invalid entry' => [['entry' => 'administrator', 'user_id' => null]], 'bound identity' => [['entry' => 'member', 'user_id' => 123]]]);

test('native guest screens reject authenticated access', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertRedirect();
})->with(['register', 'password.request', 'login.owner', 'login.member']);

test('deprecated and tokenless form routes do not render authentication targets', function () {
    $this->get('/role-selection')->assertNotFound();
    $this->get('/reset-password')->assertMethodNotAllowed();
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

test('owner verification rejects a generic intended dashboard and preserves handoff for onboarding', function () {
    $user = User::factory()->unverified()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'));

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->withSession(['url.intended' => route('dashboard')])->get($url)
        ->assertRedirect(route('weddings.onboarding.create').'?verified=1')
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

test('Google login produces the selected handoff for an existing identity', function (string $route, string $entry) {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route($route));
    $this->get(route('auth.google.redirect'))->assertRedirect();
    $this->get(route('auth.google.callback'))->assertRedirect(route($entry === 'owner' ? 'weddings.onboarding.create' : 'dashboard'))
        ->assertSessionHas('authentication_entry.handoff.entry', $entry);

    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1);
})->with(['owner' => ['login.owner', 'owner'], 'member' => ['login.member', 'member']]);

test('Google login with an unverified local identity waits for verification', function () {
    $user = User::factory()->unverified()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $googleUser = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true]);
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn($googleUser);
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route('login.owner'));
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

test('failed Google callback retains its selected origin for canonical retry', function (string $route, string $entry) {
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andThrow(new RuntimeException('OAuth failed'));
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->get(route($route));
    $this->get(route('auth.google.redirect'));
    $this->followingRedirects()->get(route('auth.google.callback'))
        ->assertSessionHas('authentication_entry.pending.entry', $entry)
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertInertia(fn (Assert $page) => $page->url(parse_url(route($route), PHP_URL_PATH))
            ->where('authenticationEntry', $entry)->where('errors.email', 'Google authentication could not be completed.'));
    $this->assertGuest();
})->with(['owner' => ['login.owner', 'owner'], 'member' => ['login.member', 'member']]);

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

test('verification preserves compatible invited destinations only with current member access', function (?string $entry, string $target, bool $accepted) {
    $user = User::factory()->unverified()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $joined = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    $unrelated = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $ownership = WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($joined)->create();
    $intended = match ($target) {
        'index' => route('invited-projects.index'),
        'show', 'removed', 'promoted', 'cancelled', 'deleted' => route('invited-projects.show', $joined),
        'owned' => route('invited-projects.show', $owned),
        'unrelated' => route('invited-projects.show', $unrelated),
        'missing' => route('invited-projects.show', 999999),
        'external' => 'https://example.com/invited-projects',
        'protocol-relative' => '//example.com/invited-projects',
        'unknown' => '/invited-projects/missing/extra',
        'mutation' => route('weddings.invitations.store', $joined),
    };
    if ($target === 'removed') {
        $membership->delete();
    } elseif ($target === 'promoted') {
        $ownership->update(['role' => 'member']);
        $membership->update(['role' => 'owner']);
    } elseif ($target === 'cancelled') {
        $joined->update(['status' => 'Cancelled']);
    } elseif ($target === 'deleted') {
        $joined->delete();
    }
    $this->get(route($entry === null ? 'login' : 'login.'.$entry));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'));
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $response = $this->withSession(['url.intended' => $intended])->get($url);

    if ($accepted) {
        $response->assertRedirect($intended);
        $targetResponse = $this->get($intended)->assertOk();
        $this->assertDatabaseHas('wedding_members', [
            'id' => $membership->id, 'user_id' => $user->id, 'wedding_id' => $joined->id, 'role' => 'member',
        ]);
        if ($entry === 'member') {
            $targetResponse->assertSessionMissing('authentication_entry.handoff');
        }
    } elseif ($entry === 'owner') {
        $response->assertRedirect(route('weddings.show', $owned).'?verified=1');
    } else {
        $response->assertRedirect(route('dashboard').'?verified=1');
    }
    $response->assertSessionMissing('url.intended')->assertSessionMissing('authentication_entry.pending');
    if ($entry === 'member' && ! $accepted) {
        $response->assertSessionHas('authentication_entry.handoff', ['entry' => 'member', 'user_id' => $user->id]);
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionHas('authentication_entry.handoff.entry', 'member');
        $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))->assertSessionMissing('authentication_entry.handoff');
    } elseif ($entry === 'owner') {
        $response->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    } else {
        $response->assertSessionMissing('authentication_entry.handoff');
    }
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([
    'member index' => ['member', 'index', true],
    'member selected incomplete project' => ['member', 'show', true],
    'generic index' => [null, 'index', true],
    'generic selected project' => [null, 'show', true],
    'member removed relationship' => ['member', 'removed', false],
    'member promoted relationship' => ['member', 'promoted', false],
    'member owner-only target' => ['member', 'owned', false],
    'member unrelated target' => ['member', 'unrelated', false],
    'member missing target' => ['member', 'missing', false],
    'member cancelled target' => ['member', 'cancelled', false],
    'member deleted target' => ['member', 'deleted', false],
    'member external target' => ['member', 'external', false],
    'member protocol-relative target' => ['member', 'protocol-relative', false],
    'member unknown target' => ['member', 'unknown', false],
    'member mutation target' => ['member', 'mutation', false],
    'owner index compatibility unchanged' => ['owner', 'index', false],
    'owner invited compatibility unchanged' => ['owner', 'show', false],
    'generic removed relationship' => [null, 'removed', false],
]);

test('an accepted verification intended does not retain permission after membership removal', function () {
    $user = User::factory()->unverified()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);
    $intended = route('invited-projects.show', $wedding);
    $this->withSession(['url.intended' => $intended])->get($url)->assertRedirect($intended);

    $membership->delete();

    $this->get($intended)->assertForbidden();
    $this->get(route('weddings.show', $wedding))->assertForbidden();
});

test('intended destinations require the matching active verified account', function (string $account) {
    $user = match ($account) {
        'unverified' => User::factory()->unverified()->create(),
        'deactivated' => User::factory()->deactivatedAt()->create(),
        default => User::factory()->create(),
    };
    $this->actingAs($user)->get(route('dashboard'));
    $candidateUser = $account === 'different' ? User::factory()->create() : $user;

    expect(app(DetermineAuthenticatedDestination::class)->acceptsIntended(
        $candidateUser, app('request'), route('invited-projects.index'),
    ))->toBe($account === 'active');
})->with(['active', 'unverified', 'deactivated', 'different']);

test('verification preserves only compatible destinations with current access', function (string $entry, string $target, bool $accepted) {
    $user = User::factory()->unverified()->create();
    $owned = Wedding::factory()->create();
    $member = Wedding::factory()->create();
    $other = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($member)->create();
    $intended = match ($target) {
        'owned' => route('weddings.show', $owned),
        'member', 'removed', 'cancelled', 'deleted' => route('weddings.show', $member),
        'other' => route('weddings.show', $other),
        'missing' => route('weddings.show', 999999),
        'owner-edit', 'ready-edit' => route('weddings.onboarding.edit', $owned),
        'incomplete-show', 'unknown-show' => route('weddings.show', $owned),
        'create' => route('weddings.onboarding.create'),
        'dashboard' => route('dashboard'),
        'profile' => route('profile.edit'),
        'mutation' => route('weddings.cancel', $owned),
        'external' => 'https://example.com/dashboard',
        'protocol-relative' => '//example.com/dashboard',
        'unknown' => '/missing-destination',
        'unverifiable' => route('auth.google.callback'),
        'malformed' => 'http://[invalid',
        'relative' => '/settings/profile?source=verification',
    };
    if (in_array($target, ['owner-edit', 'incomplete-show'], true)) {
        $owned->update(['onboarding_status' => 'incomplete']);
    }
    if ($target === 'unknown-show') {
        $owned->update(['onboarding_status' => 'unknown']);
    }
    if ($target === 'removed') {
        $membership->delete();
    }
    if ($target === 'cancelled') {
        $member->update(['status' => 'Cancelled']);
    }
    if ($target === 'deleted') {
        $member->delete();
    }
    $this->get(route('login.'.$entry));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('verification.notice'));
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    $response = $this->withSession(['url.intended' => $intended])->get($url);
    expect(app('request')->route()->getName())->toBe('verification.verify');
    expect((string) app('request')->route('id'))->toBe((string) $user->id);
    if ($accepted) {
        $response->assertRedirect($intended);
    } elseif ($entry === 'owner') {
        $fallback = $owned->onboarding_status === 'incomplete' ? route('weddings.onboarding.edit', $owned) : route('weddings.show', $owned);
        $response->assertRedirect($fallback.'?verified=1');
    } else {
        $response->assertRedirect(route('dashboard').'?verified=1');
    }
    $response->assertSessionMissing('url.intended')->assertSessionMissing('authentication_entry.pending');
    $response->assertSessionHas('authentication_entry.handoff.entry', $entry);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([
    'owner own project' => ['owner', 'owned', true],
    'owner shared member resource' => ['owner', 'member', true],
    'owner onboarding' => ['owner', 'owner-edit', true],
    'owner shared profile' => ['owner', 'profile', true],
    'owner dashboard rejected' => ['owner', 'dashboard', false],
    'owner unauthorized' => ['owner', 'other', false],
    'owner missing' => ['owner', 'missing', false],
    'owner removed membership' => ['owner', 'removed', false],
    'owner cancelled member resource' => ['owner', 'cancelled', false],
    'owner deleted resource' => ['owner', 'deleted', false],
    'owner incomplete show' => ['owner', 'incomplete-show', false],
    'owner completed onboarding rejected' => ['owner', 'ready-edit', false],
    'owner mutation rejected' => ['owner', 'mutation', false],
    'owner external' => ['owner', 'external', false],
    'owner protocol relative' => ['owner', 'protocol-relative', false],
    'owner unknown route' => ['owner', 'unknown', false],
    'owner unverifiable handler' => ['owner', 'unverifiable', false],
    'owner malformed' => ['owner', 'malformed', false],
    'member shared wedding' => ['member', 'member', true],
    'member dashboard' => ['member', 'dashboard', true],
    'member shared profile' => ['member', 'profile', true],
    'member owner onboarding' => ['member', 'owner-edit', false],
    'member initial create' => ['member', 'create', false],
    'member unknown readiness' => ['member', 'unknown-show', false],
    'member unauthorized' => ['member', 'other', false],
    'member invalid' => ['member', 'unknown', false],
    'member relative shared' => ['member', 'relative', true],
]);

test('JSON owner verification retains handoff through dashboard until the owned wedding consumer', function () {
    $user = User::factory()->unverified()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    $this->getJson($url)->assertNoContent()->assertSessionHas('authentication_entry.handoff.user_id', $user->id);
    Auth::forgetGuards();
    $this->get(route('dashboard'))->assertRedirect(route('weddings.show', $wedding))->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    $this->get(route('weddings.show', $wedding))->assertOk()->assertSessionMissing('authentication_entry.handoff');
    $this->get(route('dashboard'))->assertRedirect(route('weddings.show', $wedding));
});

test('JSON member verification returns 204 and retains handoff until the invited consumer', function () {
    $user = User::factory()->unverified()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->get(route('login.member'))->assertOk();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('authentication_entry.pending', ['entry' => 'member', 'user_id' => $user->id])
        ->assertSessionMissing('authentication_entry.handoff');
    $this->assertAuthenticatedAs($user);
    $this->get(route('verification.notice'))->assertOk();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->getJson($url)->assertNoContent()
        ->assertSessionMissing('authentication_entry.pending')
        ->assertSessionHas('authentication_entry.handoff', ['entry' => 'member', 'user_id' => $user->id]);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Auth::forgetGuards();
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
    $this->assertAuthenticatedAs($user->fresh());
    $this->get(route('invited-projects.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('invitedWeddings', 1)
        ->where('invitedWeddings.0.membershipId', $membership->id)
        ->where('invitedWeddings.0.wedding.id', $wedding->id));
    $this->get(route('invited-projects.show', $wedding))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))->assertSessionMissing('authentication_entry.handoff');
});

test('intended matching leaves the verification route and resolver intact', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $this->actingAs($user)->get(route('dashboard'));
    $request = app('request');
    $currentRoute = $request->route();
    $parameters = $currentRoute->parameters();
    expect(app(DetermineAuthenticatedDestination::class)->acceptsIntended($user, $request, route('weddings.show', $wedding)))->toBeTrue();
    expect($request->route())->toBe($currentRoute);
    expect($currentRoute->parameters())->toBe($parameters);
    expect($request->user()->is($user))->toBeTrue();
});

test('normal Google and reactivation resolve current owner readiness directly', function (string $caller, string $readiness) {
    $user = $caller === 'google'
        ? User::factory()->withGoogleIdentity()->create()
        : User::factory()->deactivatedAt()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    if ($caller === 'google') {
        $identity = $user->authenticationIdentities()->firstOrFail();
        $provider = Mockery::mock();
        $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
        $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
            'id' => $identity->provider_user_id, 'email' => $user->email, 'email_verified' => true,
        ]));
        Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);
        $this->get(route('login.owner'));
        $this->get(route('auth.google.redirect'));
        $response = $this->get(route('auth.google.callback'));
    } else {
        $this->get(route('login.owner'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('account.reactivate.show'));
        $response = $this->post(route('account.reactivate.store'));
    }
    $response->assertRedirect(route($readiness === 'completed' ? 'weddings.show' : 'weddings.onboarding.edit', $wedding))
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
})->with([
    'google ready' => ['google', 'completed'],
    'google incomplete' => ['google', 'incomplete'],
    'reactivation ready' => ['reactivation', 'completed'],
    'reactivation incomplete' => ['reactivation', 'incomplete'],
]);

test('invalid and expired signatures retain pending owner navigation without verifying', function (bool $expired) {
    $user = User::factory()->unverified()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $url = URL::temporarySignedRoute('verification.verify', $expired ? now()->subMinute() : now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);
    $this->get($expired ? $url : $url.'&tampered=1')->assertForbidden()
        ->assertSessionHas('authentication_entry.pending.user_id', $user->id)->assertSessionMissing('authentication_entry.handoff');
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->with([false, true]);

test('generic and member login bypass owner integrity resolution', function (?string $entry) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'unknown']);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $wedding->delete();

    $this->get(route($entry === null ? 'login' : 'login.member'));
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect(route('dashboard'));
    if ($entry === null) {
        $response->assertSessionMissing('authentication_entry.handoff');
    } else {
        $response->assertSessionHas('authentication_entry.handoff.entry', 'member');
    }
    if ($entry === null) {
        $this->get(route('dashboard'))->assertOk();
    } else {
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionHas('authentication_entry.handoff.entry', 'member');
        $this->get(route('invited-projects.index'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
    }
})->with(['generic' => [null], 'member' => ['member']]);

test('verification rejects an onboarding intended after owner demotion', function () {
    $user = User::factory()->unverified()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    $membership = WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verification.notice'));
    $membership->update(['role' => 'member']);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->withSession(['url.intended' => route('weddings.onboarding.edit', $wedding)])->get($url)
        ->assertRedirect(route('weddings.onboarding.create').'?verified=1')
        ->assertSessionMissing('url.intended')
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');

    $this->get(route('weddings.show', $wedding))->assertOk();
    $this->get(route('weddings.onboarding.edit', $wedding))->assertForbidden();
    expect($membership->fresh()->role)->toBe('member');
});

test('verification discards navigation bound to another identity', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->withSession([
        'authentication_entry.pending' => ['entry' => 'owner', 'user_id' => $other->id],
        'url.intended' => '/unknown-destination',
    ])->get($url)->assertRedirect(route('dashboard').'?verified=1')
        ->assertSessionMissing('authentication_entry.pending')
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionMissing('url.intended');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
