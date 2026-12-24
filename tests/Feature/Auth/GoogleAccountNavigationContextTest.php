<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Actions\Weddings\ResolveNavigationContext;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery\MockInterface;

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    Mail::fake();
});

/**
 * Fake the stateful Google provider while emulating Socialite state checks.
 */
function galNavFakeGoogleProvider(array $attributes): MockInterface
{
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', $state = 'gal-nav-state-'.Str::random(20));

        return redirect('https://accounts.google.com/o/oauth2/v2/auth');
    });
    $provider->shouldReceive('user')->andReturnUsing(function () use ($attributes) {
        $expected = request()->session()->pull('state');

        if (! is_string($expected) || ! hash_equals($expected, (string) request()->input('state'))) {
            throw new InvalidStateException;
        }

        return GoogleUser::fake($attributes);
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    return $provider;
}

/**
 * @return array{0: User, 1: Wedding, 2: array{nav_origin: string, nav_wedding: string}}
 */
function galNavScopedFixture(string $role = 'owner'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $member = WeddingMember::factory()->for($user)->for($wedding);
    $member = $role === 'owner' ? $member->owner() : $member;
    $member->create();

    return [$user, $wedding, [
        'nav_origin' => 'wedding-dashboard',
        'nav_wedding' => (string) $wedding->id,
    ]];
}

test('successful Link returns to the same authorized Wedding scoped Security', function () {
    [$user, $wedding, $query] = galNavScopedFixture();
    galNavFakeGoogleProvider(['id' => 'nav-success-subject', 'email' => 'nav.success@example.com', 'email_verified' => true]);

    $this->actingAs($user)->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->id));

    $this->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit', $query));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.origin', 'wedding-dashboard')
            ->where('navigationContext.weddingId', (string) $wedding->id)
            ->where('navigationContext.returnTarget', route('weddings.show', (string) $wedding->id, false)));
});

test('rejected Link keeps the scoped context and leaves the generic conflict visible on the final page', function (string $mechanism) {
    [$user, $wedding, $query] = galNavScopedFixture();

    if ($mechanism === 'subject') {
        $owner = User::factory()->withGoogleIdentity()->create();
        $subject = $owner->authenticationIdentities()->sole()->provider_user_id;
        $email = 'nav.conflict@example.com';
    } else {
        User::factory()->create(['email' => 'nav.claimed@example.test']);
        $subject = 'nav-email-conflict-subject';
        $email = 'Nav.Claimed@Example.test';
    }

    galNavFakeGoogleProvider(['id' => $subject, 'email' => $email, 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();

    $response = $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']));

    $response->assertRedirect(route('security.edit', $query))
        ->assertSessionHasErrors('google_link');

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->id)
            ->where('errors.google_link', 'Google account cannot be connected. Use another account.'));
})->with(['foreign subject' => ['subject'], 'foreign local email' => ['email']]);

test('matched OAuth cancellation keeps the scoped context', function () {
    [$user, , $query] = galNavScopedFixture();
    $provider = galNavFakeGoogleProvider(['id' => 'nav-cancel-subject', 'email' => 'nav.cancel@example.com', 'email_verified' => true]);
    $provider->shouldReceive('user')->never();

    $this->actingAs($user)->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'error' => 'access_denied']))
        ->assertRedirect(route('security.edit', $query))
        ->assertSessionHas('status', 'Google account connection was cancelled.');
});

test('callback navigation hints cannot override the operation saved context', function () {
    [$user, $wedding, $query] = galNavScopedFixture();
    $foreign = Wedding::factory()->create();
    galNavFakeGoogleProvider(['id' => 'nav-override-subject', 'email' => 'nav.override@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', [
        'state' => session('state'),
        'code' => 'code',
        'nav_origin' => 'wedding-dashboard',
        'nav_wedding' => (string) $foreign->id,
    ]))->assertRedirect(route('security.edit', $query));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.weddingId', (string) $wedding->id));
});

test('membership removal during OAuth falls back to default Security without a privileged menu', function () {
    [$user, $wedding, $query] = galNavScopedFixture();
    galNavFakeGoogleProvider(['id' => 'nav-removed-subject', 'email' => 'nav.removed@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();
    $wedding->memberships()->where('user_id', $user->id)->delete();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'none')
            ->where('navigationContext.weddingId', null));
});

test('foreign Wedding hints at Link start are never saved as return context', function () {
    [$user, , $query] = galNavScopedFixture();
    $foreign = Wedding::factory()->create();
    galNavFakeGoogleProvider(['id' => 'nav-foreign-subject', 'email' => 'nav.foreign@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', [
        'nav_origin' => 'wedding-dashboard',
        'nav_wedding' => (string) $foreign->id,
    ]), ['current_password' => 'password'])->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', $query['nav_wedding']));
});

test('account origin Link returns to account Security without a fabricated Wedding', function () {
    $user = User::factory()->create();
    galNavFakeGoogleProvider(['id' => 'nav-account-subject', 'email' => 'nav.account@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', ['nav_origin' => 'account']), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.origin', 'account')
            ->where('navigationContext.weddingId', null));
});

test('invited-projects origin Link returns invited without a fabricated Wedding', function () {
    $user = User::factory()->create();
    galNavFakeGoogleProvider(['id' => 'nav-invited-subject', 'email' => 'nav.invited@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', ['nav_origin' => 'invited-projects']), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit', ['nav_origin' => 'invited-projects']));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit', ['nav_origin' => 'invited-projects']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.origin', 'invited-projects')
            ->where('navigationContext.weddingId', null));
});

test('member role Link keeps the same authorized Wedding scope', function () {
    [$user, $wedding, $query] = galNavScopedFixture('member');
    galNavFakeGoogleProvider(['id' => 'nav-member-subject', 'email' => 'nav.member@example.com', 'email_verified' => true]);

    $this->actingAs($user)->post(route('security.google.link', $query), ['current_password' => 'password'])
        ->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit', $query));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->id));
});

test('saved return context revalidator accepts only canonical authorized data', function (string $case) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();
    $foreign = Wedding::factory()->create();

    $stored = match ($case) {
        'authorized wedding' => ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id],
        'authorized invited' => ['nav_origin' => 'invited-projects'],
        'foreign wedding' => ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $foreign->id],
        'extra key' => ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id, 'nav_return' => 'https://evil.example'],
        'array value' => ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => ['1']],
        'wedding without origin' => ['nav_wedding' => (string) $wedding->id],
        'origin without wedding' => ['nav_origin' => 'wedding-dashboard'],
    };

    $expected = match ($case) {
        'authorized wedding' => ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->id],
        'authorized invited' => ['nav_origin' => 'invited-projects'],
        default => [],
    };

    expect(app(ResolveNavigationContext::class)->revalidateReturnQuery($user, $stored))->toBe($expected);
})->with([
    'authorized wedding', 'authorized invited', 'foreign wedding', 'extra key',
    'array value', 'wedding without origin', 'origin without wedding',
]);

test('successful Unlink keeps the scoped context', function () {
    [$user, $wedding, $query] = galNavScopedFixture();
    $user->authenticationIdentities()->create([
        'provider' => 'google',
        'provider_user_id' => 'nav-unlink-subject',
        'provider_email' => 'nav.unlink@example.com',
    ]);

    $this->actingAs($user)->post(route('security.google.unlink', $query), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit', $query))
        ->assertSessionHas('status', 'Google account disconnected.');

    $this->get(route('security.edit', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->id));
});

test('wrong Unlink password retains the scoped page query', function () {
    [$user, , $query] = galNavScopedFixture();
    $user->authenticationIdentities()->create([
        'provider' => 'google',
        'provider_user_id' => 'nav-unlink-wrong-password-subject',
        'provider_email' => 'nav.unlink.wrong@example.com',
    ]);

    $this->actingAs($user)->post(route('security.google.unlink', $query), ['current_password' => 'wrong-password'])
        ->assertRedirect(route('security.edit', $query))
        ->assertSessionHasErrors('current_password');
});
