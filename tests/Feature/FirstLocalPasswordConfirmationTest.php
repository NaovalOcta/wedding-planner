<?php

use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    config(['session.driver' => 'database']);
});

function mockStatefulFirstPasswordGoogle(User $user, array &$history, bool $cancelled = false): void
{
    $handler = HandlerStack::create(new MockHandler([
        $cancelled ? new Response(400, [], '{"error":"invalid_request"}') : new Response(200, [], json_encode(['access_token' => 'test-token'], JSON_THROW_ON_ERROR)),
        new Response(200, [], json_encode(['sub' => $user->authenticationIdentities()->firstOrFail()->provider_user_id, 'email' => $user->email, 'email_verified' => true], JSON_THROW_ON_ERROR)),
    ]));
    $handler->push(Middleware::history($history));
    $client = new Client([...config('services.google.guzzle'), 'handler' => $handler]);
    Socialite::shouldReceive('driver')->with('google')->andReturnUsing(
        fn () => (new GoogleProvider(request(), 'test-client', 'test-secret', route('auth.google.callback')))->setHttpClient($client),
    );
}

test('a replaced pending operation rejects its old callback without consuming the current Socialite state', function () {
    $user = User::factory()->googleOnly()->create();
    $history = [];
    mockStatefulFirstPasswordGoogle($user, $history);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->get(route('user-password.google-confirmation'))->assertRedirect();
    $oldState = session('state');
    $oldOperation = session('first_local_password_pending.operation_id');
    $this->get(route('user-password.google-confirmation'))->assertRedirect();
    $newState = session('state');
    $newOperation = session('first_local_password_pending.operation_id');

    $this->get(route('auth.google.callback', ['state' => $oldState, 'code' => 'old-code']))
        ->assertSessionHasErrors('account')->assertSessionHas('state', $newState)
        ->assertSessionHas('first_local_password_pending.operation_id', $newOperation)
        ->assertSessionMissing('first_local_password_proof');
    expect($history)->toBeEmpty();
    expect($newOperation)->not->toBe($oldOperation);

    $this->get(route('auth.google.callback', ['state' => $newState, 'code' => 'current-code']))
        ->assertRedirect(route('security.edit'))->assertSessionMissing('first_local_password_pending')
        ->assertSessionMissing('state')->assertSessionHas('first_local_password_proof.operation_id', $newOperation);
    expect($history)->toHaveCount(2);
    foreach ($history as $exchange) {
        expect($exchange['options']['timeout'])->toBe(10);
        expect($exchange['options']['connect_timeout'])->toBe(5);
        expect($exchange['options']['allow_redirects'])->toBeFalse();
    }

    $proof = session('first_local_password_proof');
    $this->get(route('auth.google.callback', ['state' => $newState, 'code' => 'current-code']))->assertSessionHasErrors('google_link');
    expect(session('first_local_password_proof'))->toBe($proof);
    expect($history)->toHaveCount(2);
    expect(User::count())->toBe(1);
    $this->assertAuthenticatedAs($user);
});

test('expired missing and cancelled first password operations never issue a proof and preserve entry context', function (string $failure) {
    $this->freezeTime();
    $user = User::factory()->googleOnly()->create();
    $history = [];
    mockStatefulFirstPasswordGoogle($user, $history, $failure === 'cancelled');
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->withSession(['authentication_entry.pending' => ['entry' => 'member', 'user_id' => $user->id]])
        ->get(route('user-password.google-confirmation'))->assertRedirect();
    $state = session('state');

    if ($failure === 'expired') {
        $this->travel(5)->minutes();
    } elseif ($failure === 'missing') {
        session()->forget('first_local_password_pending');
        session()->save();
    }

    $this->get(route('auth.google.callback', ['state' => $state, 'error' => 'access_denied']))
        ->assertRedirect(route('security.edit'))->assertSessionHasErrors('account')
        ->assertSessionMissing('first_local_password_proof')->assertSessionMissing('first_local_password_pending')
        ->assertSessionMissing('google_auth_intent')->assertSessionHas('authentication_entry.pending.entry', 'member');

    expect($history)->toHaveCount($failure === 'cancelled' ? 1 : 0);
    expect($user->fresh()->password)->toBeNull();
    expect(User::count())->toBe(1);
    $this->assertAuthenticatedAs($user);
})->with(['expired', 'missing', 'cancelled']);

test('switching OAuth intent clears first password state and retains existing entry validation rules', function (string $route) {
    $user = User::factory()->googleOnly()->create();
    $history = [];
    mockStatefulFirstPasswordGoogle($user, $history);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->withSession(['authentication_entry.pending' => ['entry' => 'owner', 'user_id' => $user->id]])
        ->get(route('user-password.google-confirmation'))->assertRedirect();

    $response = $this->get(route($route))->assertRedirect()->assertSessionMissing('first_local_password_pending')
        ->assertSessionMissing('first_local_password_proof');

    if ($route === 'auth.google.redirect') {
        $response->assertSessionMissing('authentication_entry.pending');
    } else {
        $response->assertSessionHas('authentication_entry.pending.entry', 'owner');
    }

    expect($history)->toBeEmpty();
    $this->assertAuthenticatedAs($user);
})->with(['auth.google.redirect', 'auth.google.sensitive.redirect']);

test('OAuth session lock timeout returns retryable failure before provider and session mutation', function (string $route) {
    $user = User::factory()->googleOnly()->create();
    $sessionId = app('session')->driver()->getId();
    $this->withCookie(config('session.cookie'), $sessionId);
    $this->actingAs($user)->withSession(['google_auth_intent' => 'first_local_password', 'first_local_password_pending' => ['operation_id' => 'retained']]);
    $lock = Mockery::mock();
    $lock->shouldReceive('betweenBlockedAttemptsSleepFor')->with(50)->once()->andReturnSelf();
    $lock->shouldReceive('block')->with(10)->once()->andThrow(new LockTimeoutException);
    $lock->shouldReceive('release')->once();
    Cache::shouldReceive('driver')->andReturnSelf();
    Cache::shouldReceive('lock')->with('session:'.$sessionId, 120)->once()->andReturn($lock);
    Socialite::shouldReceive('driver')->never();

    $response = $route === 'user-password.store' ? $this->post(route($route), []) : $this->get(route($route));
    $response->assertServiceUnavailable()->assertHeader('Retry-After', '10')
        ->assertContent('Permintaan belum dapat diproses. Silakan coba kembali.');

    expect(session('first_local_password_pending.operation_id'))->toBe('retained');
    expect($user->fresh()->password)->toBeNull();
})->with(['OAuth callback' => ['auth.google.callback'], 'first local password mutation' => ['user-password.store']]);

test('first password confirmation uses only the same linked Google subject and never creates an account', function (bool $matching) {
    $user = User::factory()->googleOnly()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('redirect')->once()->andReturnUsing(function () {
        request()->session()->put('state', 'test-oauth-state');

        return redirect('https://accounts.google.com/');
    });
    $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
        'id' => $matching ? $identity->provider_user_id : 'unlinked-subject',
        'email' => 'unlinked@example.com',
    ]));
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);

    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->get(route('user-password.google-confirmation'))->assertRedirect();
    $response = $this->get(route('auth.google.callback', ['state' => 'test-oauth-state']));

    $response->assertRedirect(route('security.edit'));
    expect(User::count())->toBe(1);
    expect($user->authenticationIdentities()->count())->toBe(1);
    expect($user->fresh()->password)->toBeNull();

    if ($matching) {
        $response->assertSessionHas('first_local_password_proof.user_id', $user->id);
        $this->post(route('user-password.store'), ['password' => 'first-password', 'password_confirmation' => 'first-password'])
            ->assertSessionHasNoErrors()->assertSessionMissing('first_local_password_proof');
        expect(Hash::check('first-password', $user->fresh()->password))->toBeTrue();
        $this->assertAuthenticatedAs($user);
    } else {
        $response->assertSessionHasErrors('account')->assertSessionMissing('first_local_password_proof');
    }
})->with(['same subject' => [true], 'different subject' => [false]]);

test('a first password cannot be created without a valid unexpired session-bound operation proof', function (string $invalid) {
    $this->freezeTime();
    $user = User::factory()->googleOnly()->create();
    $proof = [
        'user_id' => $user->id,
        'subject' => $user->authenticationIdentities()->firstOrFail()->provider_user_id,
        'session' => hash('sha256', app('session')->driver()->getId()),
        'operation' => 'first_local_password',
        'expires_at' => now()->addMinutes(5)->timestamp,
    ];
    $proof = match ($invalid) {
        'missing' => null,
        'expired' => [...$proof, 'expires_at' => now()->timestamp],
        'subject' => [...$proof, 'subject' => 'wrong-subject'],
        'operation' => [...$proof, 'operation' => 'permanent_deletion'],
        'session' => [...$proof, 'session' => 'wrong-session'],
        'user' => [...$proof, 'user_id' => $user->id + 1],
    };

    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->withSession(['first_local_password_proof' => $proof])
        ->post(route('user-password.store'), ['password' => 'first-password', 'password_confirmation' => 'first-password'])
        ->assertSessionHasErrors('account');

    expect($user->fresh()->password)->toBeNull();
    $this->assertAuthenticatedAs($user);
})->with(['missing', 'expired', 'subject', 'operation', 'session', 'user']);

test('invalid OAuth state never issues a first password proof or creates an account', function () {
    $user = User::factory()->googleOnly()->create();
    config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret', 'services.google.redirect' => route('auth.google.callback')]);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->actingAs($user)->get(route('user-password.google-confirmation'))->assertRedirect();

    $this->get(route('auth.google.callback', ['state' => 'invalid-state', 'code' => 'unused']))
        ->assertRedirect(route('security.edit'))->assertSessionHasErrors('account')
        ->assertSessionMissing('first_local_password_proof');

    expect(User::count())->toBe(1);
    expect($user->fresh()->password)->toBeNull();
});
