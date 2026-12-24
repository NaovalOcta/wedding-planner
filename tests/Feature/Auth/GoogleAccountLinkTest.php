<?php

use App\Actions\Auth\TrackAuthSessionVersion;
use App\Mail\GoogleAccountConnectionChangedMail;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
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
function galFakeGoogleProvider(array $attributes): MockInterface
{
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', $state = 'gal-state-'.Str::random(20));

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

function galStartLink(User $user, string $password = 'password'): TestResponse
{
    return test()->actingAs($user)->post(route('security.google.link'), ['current_password' => $password]);
}

test('successful Link attaches Google to the existing user and preserves the initiating principal', function () {
    $user = User::factory()->create();
    $emailBefore = $user->email;
    $passwordBefore = $user->password;
    $otherUser = User::factory()->create();
    $oldRemember = $user->remember_token;
    $otherSession = Str::random(40);
    $siblingSession = Str::random(40);
    DB::table('sessions')->insert([
        ['id' => $otherSession, 'user_id' => $otherUser->id, 'payload' => '', 'last_activity' => time()],
        ['id' => $siblingSession, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
    ]);
    galFakeGoogleProvider(['id' => 'google-subject-success', 'email' => 'google.owner@example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $initiatingSession = app('session')->driver()->getId();

    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasNoErrors();

    $user->refresh();
    $identity = $user->authenticationIdentities()->sole();

    expect($identity->provider)->toBe('google')
        ->and($identity->provider_user_id)->toBe('google-subject-success')
        ->and($identity->provider_email)->toBe('google.owner@example.com')
        ->and($user->auth_session_version)->toBe(1)
        ->and($user->remember_token)->not->toBe($oldRemember)
        ->and($user->email)->toBe($emailBefore)
        ->and($user->password)->toBe($passwordBefore);

    $this->assertAuthenticatedAs($user);
    expect(DB::table('sessions')->where('id', $siblingSession)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $otherSession)->exists())->toBeTrue()
        ->and(app('session')->driver()->getId())->not->toBe($initiatingSession)
        ->and(TrackAuthSessionVersion::read(request()))->toBe(['user_id' => $user->id, 'version' => 1]);

    Mail::assertSent(GoogleAccountConnectionChangedMail::class, function (GoogleAccountConnectionChangedMail $mail) use ($user): bool {
        return $mail->hasTo($user->email) && $mail->action === 'linked';
    });
    Mail::assertSentCount(1);
});

test('Link requires the correct current password on every start and creates no pending operation otherwise', function (string $password) {
    $user = User::factory()->create();
    Socialite::shouldReceive('driver')->never();

    galStartLink($user, $password)->assertSessionHasErrors('current_password');

    expect(session()->has('google_account_link_pending'))->toBeFalse()
        ->and($user->fresh()->auth_session_version)->toBe(0)
        ->and($user->authenticationIdentities()->count())->toBe(0);
})->with(['wrong password' => ['wrong-password'], 'missing password' => ['']]);

test('Link start rejects already connected accounts', function () {
    $connected = User::factory()->withGoogleIdentity()->create();
    Socialite::shouldReceive('driver')->never();

    $this->actingAs($connected)
        ->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link');
    expect(session()->has('google_account_link_pending'))->toBeFalse();
});

test('Link start is forbidden for Google-only accounts without a local password', function () {
    Socialite::shouldReceive('driver')->never();
    $googleOnly = User::factory()->googleOnly()->create();

    $this->actingAs($googleOnly)
        ->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertForbidden();

    expect(session()->has('google_account_link_pending'))->toBeFalse();
});

test('guests and unverified users cannot start Link', function () {
    $this->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertRedirect(route('login.owner'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)
        ->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertRedirect(route('verification.notice'));

    expect(session()->has('google_account_link_pending'))->toBeFalse();
});

test('invalid state never exchanges the provider or clears the newer pending operation', function () {
    $user = User::factory()->create();
    $provider = galFakeGoogleProvider(['id' => 'google-subject', 'email' => 'google@example.com', 'email_verified' => true]);
    $provider->shouldReceive('user')->never();

    galStartLink($user)->assertRedirect();
    $oldState = session('state');
    $oldOperation = session('google_account_link_pending.operation_id');
    galStartLink($user)->assertRedirect();
    $newState = session('state');
    $newOperation = session('google_account_link_pending.operation_id');

    $this->get(route('auth.google.callback', ['state' => $oldState, 'code' => 'old-code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link')
        ->assertSessionHas('state', $newState)
        ->assertSessionHas('google_account_link_pending.operation_id', $newOperation);

    expect($newOperation)->not->toBe($oldOperation)
        ->and($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0);
    Mail::assertNothingSent();
});

test('the exact five minute expiry boundary rejects Link before provider exchange', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $provider = galFakeGoogleProvider(['id' => 'google-subject', 'email' => 'google@example.com', 'email_verified' => true]);
    $provider->shouldReceive('user')->never();

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->travel(5)->minutes();

    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link')
        ->assertSessionMissing('google_account_link_pending');

    expect($user->authenticationIdentities()->count())->toBe(0);
});

test('a matched cancellation consumes only its operation and never exchanges the provider', function () {
    $user = User::factory()->create();
    $provider = galFakeGoogleProvider(['id' => 'google-subject', 'email' => 'google@example.com', 'email_verified' => true]);
    $provider->shouldReceive('user')->never();

    galStartLink($user)->assertRedirect();
    $state = session('state');

    $this->get(route('auth.google.callback', ['state' => $state, 'error' => 'access_denied']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('status', 'Google account connection was cancelled.')
        ->assertSessionMissing('google_account_link_pending');

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0);
    Mail::assertNothingSent();
});

test('a replayed callback cannot repeat the committed Link', function () {
    $user = User::factory()->create();
    galFakeGoogleProvider(['id' => 'google-subject-replay', 'email' => 'google@example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link');

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);
});

test('a foreign subject owner is rejected without disclosure or transfer', function () {
    $user = User::factory()->create();
    $owner = User::factory()->withGoogleIdentity()->create();
    $foreign = $owner->authenticationIdentities()->firstOrFail();
    galFakeGoogleProvider(['id' => $foreign->provider_user_id, 'email' => 'google@example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link');

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($foreign->fresh()->user_id)->toBe($owner->id)
        ->and($user->fresh()->auth_session_version)->toBe(0);
    Mail::assertNothingSent();
});

test('another local email owner blocks Link', function (bool $inactive) {
    $user = User::factory()->create();
    $ownerFactory = User::factory();
    if ($inactive) {
        $ownerFactory = $ownerFactory->deactivatedAt();
    }
    $ownerFactory->create(['email' => 'google.claimed@example.com']);
    galFakeGoogleProvider(['id' => 'google-subject-email-conflict', 'email' => 'Google.Claimed@Example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link');

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0);
})->with(['active owner' => [false], 'inactive owner' => [true]]);

test('a different free Google email links successfully', function () {
    $user = User::factory()->create(['email' => 'local.owner@example.com']);
    galFakeGoogleProvider(['id' => 'google-subject-email-free', 'email' => 'google.free@example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));

    expect($user->authenticationIdentities()->sole()->provider_email)->toBe('google.free@example.com')
        ->and($user->fresh()->email)->toBe('local.owner@example.com');
});

test('unverified provider claims fail closed without identity or fallback login', function () {
    $user = User::factory()->create();
    galFakeGoogleProvider(['id' => 'google-subject-unverified', 'email' => 'google@example.com', 'email_verified' => false]);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_link');

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
    $this->assertAuthenticatedAs($user);
});

test('credential epoch password or lifecycle changes during OAuth cannot commit Link', function (string $change) {
    $user = User::factory()->create();
    $exchanges = 0;
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', $state = 'gal-state-'.Str::random(20));

        return redirect('https://accounts.google.com/');
    });
    $provider->shouldReceive('user')->andReturnUsing(function () use ($user, $change, &$exchanges) {
        $exchanges++;
        request()->session()->pull('state');
        match ($change) {
            'epoch' => DB::table('users')->where('id', $user->id)->update(['auth_session_version' => DB::raw('auth_session_version + 1')]),
            'password' => DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('replacement-password')]),
            'lifecycle' => DB::table('users')->where('id', $user->id)->update(['account_status' => 'deactivated', 'deactivated_at' => now()]),
        };

        return GoogleUser::fake(['id' => 'google-subject-race', 'email' => 'google@example.com', 'email_verified' => true]);
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect();

    expect($exchanges)->toBe(1)
        ->and($user->authenticationIdentities()->count())->toBe(0);
    Mail::assertNothingSent();
})->with(['epoch', 'password', 'lifecycle']);

test('Link uses the real Socialite state lifecycle and bounded provider HTTP', function () {
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => route('auth.google.callback'),
    ]);
    $user = User::factory()->create();
    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'test-token'], JSON_THROW_ON_ERROR)),
        new Response(200, [], json_encode(['sub' => 'real-state-subject', 'email' => 'real@example.com', 'email_verified' => true], JSON_THROW_ON_ERROR)),
    ]));
    $handler->push(Middleware::history($history));
    $client = new Client([...config('services.google.guzzle'), 'handler' => $handler]);
    Socialite::shouldReceive('driver')->with('google')->andReturnUsing(
        fn () => (new GoogleProvider(request(), 'test-client', 'test-secret', route('auth.google.callback')))->setHttpClient($client),
    );

    galStartLink($user)->assertRedirect();
    $state = session('state');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'valid-code']))
        ->assertRedirect(route('security.edit'));

    expect($history)->toHaveCount(2);
    foreach ($history as $exchange) {
        expect($exchange['options']['timeout'])->toBe(10)
            ->and($exchange['options']['connect_timeout'])->toBe(5)
            ->and($exchange['options']['allow_redirects'])->toBeFalse();
    }
    expect($user->authenticationIdentities()->sole()->provider_user_id)->toBe('real-state-subject');
});

test('repeated Link starts are throttled', function () {
    $user = User::factory()->create();
    Socialite::shouldReceive('driver')->never();

    foreach (range(1, 6) as $attempt) {
        galStartLink($user, 'wrong-password')->assertSessionHasErrors('current_password');
    }

    galStartLink($user, 'wrong-password')->assertTooManyRequests();
});

test('Link start returns the Inertia external location contract', function () {
    $user = User::factory()->create();
    galFakeGoogleProvider(['id' => 'inertia-location-subject', 'email' => 'inertia@example.com', 'email_verified' => true]);

    $this->actingAs($user)
        ->withHeader('X-Inertia', 'true')
        ->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://accounts.google.com/o/oauth2/v2/auth');
});

test('a session lock timeout on a Google account route returns the scoped retryable response', function (string $route) {
    $user = User::factory()->create();
    $sessionId = app('session')->driver()->getId();
    $this->withCookie(config('session.cookie'), $sessionId);
    $lock = Mockery::mock();
    $lock->shouldReceive('betweenBlockedAttemptsSleepFor')->with(50)->once()->andReturnSelf();
    $lock->shouldReceive('block')->with(10)->once()->andThrow(new LockTimeoutException);
    $lock->shouldReceive('release')->once();
    Cache::shouldReceive('driver')->andReturnSelf();
    Cache::shouldReceive('lock')->with('session:'.$sessionId, 120)->once()->andReturn($lock);
    Socialite::shouldReceive('driver')->never();

    $this->actingAs($user)->post(route($route), ['current_password' => 'password'])
        ->assertServiceUnavailable()
        ->assertHeader('Retry-After', '10')
        ->assertContent('Permintaan belum dapat diproses. Silakan coba kembali.');

    expect(session()->has('google_account_link_pending'))->toBeFalse()
        ->and($user->fresh()->auth_session_version)->toBe(0);
})->with(['security.google.link', 'security.google.unlink']);

test('manual password login after Link still resolves the same user', function () {
    $user = User::factory()->create();
    galFakeGoogleProvider(['id' => 'post-link-login-subject', 'email' => 'post.link@example.com', 'email_verified' => true]);

    galStartLink($user)->assertRedirect();
    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    expect($user->authenticationIdentities()->count())->toBe(1);
});

test('a provider exception consumes the matched operation so a replay cannot retry it', function () {
    $user = User::factory()->create();
    $calls = 0;
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', $state = 'gal-state-exception');

        return redirect('https://accounts.google.com/');
    });
    $provider->shouldReceive('user')->andReturnUsing(function () use (&$calls) {
        $calls++;
        request()->session()->pull('state');

        if ($calls === 1) {
            throw new RuntimeException('Provider unavailable');
        }

        return GoogleUser::fake(['id' => 'exception-subject', 'email' => 'exception@example.com', 'email_verified' => true]);
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    galStartLink($user)->assertRedirect();
    $state = session('state');

    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))->assertSessionHasErrors('google_link');
    $this->get(route('auth.google.callback', ['state' => $state, 'code' => 'code']))
        ->assertRedirect(route('security.edit'))->assertSessionHasErrors('google_link');

    expect($calls)->toBe(1)
        ->and($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0);
});
