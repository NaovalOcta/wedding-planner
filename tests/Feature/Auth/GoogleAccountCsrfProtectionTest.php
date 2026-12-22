<?php

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    Mail::fake();
});

/**
 * The real framework CSRF middleware with only the test-environment bypass
 * disabled, so the actual token comparison runs inside the actual route stack.
 */
class GalCsrfEnforcingMiddleware extends PreventRequestForgery
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}

function galWithRealCsrf(TestCase $test): void
{
    $router = app('router');
    $groups = $router->getMiddlewareGroups();

    if (! isset($groups['web'])) {
        $test->get(route('login.owner'));
        $groups = $router->getMiddlewareGroups();
    }

    $groups['web'] = array_map(
        fn (string $middleware): string => is_a($middleware, PreventRequestForgery::class, true)
            ? GalCsrfEnforcingMiddleware::class
            : $middleware,
        $groups['web'],
    );
    $router->middlewareGroup('web', $groups['web']);
}

function galFakeGoogleStart(): void
{
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', 'csrf-test-state');

        return redirect('https://accounts.google.com/');
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

test('Link rejects missing and mismatched CSRF tokens without side effects', function (string $token) {
    galWithRealCsrf($this);
    $user = User::factory()->create();
    $remember = $user->remember_token;
    Socialite::shouldReceive('driver')->never();

    $input = ['current_password' => 'password'];
    if ($token !== '') {
        $input['_token'] = $token;
    }

    $this->actingAs($user)
        ->post(route('security.google.link'), $input)
        ->assertStatus(419);

    expect(session()->has('google_account_link_pending'))->toBeFalse()
        ->and($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0)
        ->and($user->fresh()->remember_token)->toBe($remember);
    $this->assertAuthenticatedAs($user);
    Mail::assertNothingSent();
})->with(['missing token' => [''], 'mismatched token' => ['not-the-session-token']]);

test('Unlink rejects missing and mismatched CSRF tokens and retains the identity', function (string $token) {
    galWithRealCsrf($this);
    $user = User::factory()->withGoogleIdentity()->create();
    $remember = $user->remember_token;
    $otherSession = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $otherSession, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
    ]);

    $input = ['current_password' => 'password'];
    if ($token !== '') {
        $input['_token'] = $token;
    }

    $this->actingAs($user)
        ->post(route('security.google.unlink'), $input)
        ->assertStatus(419);

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->fresh()->auth_session_version)->toBe(0)
        ->and($user->fresh()->remember_token)->toBe($remember)
        ->and(DB::table('sessions')->where('id', $otherSession)->exists())->toBeTrue();
    Mail::assertNothingSent();
})->with(['missing token' => [''], 'mismatched token' => ['not-the-session-token']]);

test('a legitimate CSRF token still allows Link and Unlink', function () {
    galWithRealCsrf($this);
    galFakeGoogleStart();
    $user = User::factory()->create();
    $token = app('session')->driver()->token();

    $this->actingAs($user)
        ->post(route('security.google.link'), ['current_password' => 'password', '_token' => $token])
        ->assertRedirect();

    expect(session()->has('google_account_link_pending'))->toBeTrue();
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $token = app('session')->driver()->token();
    $user->authenticationIdentities()->create([
        'provider' => 'google',
        'provider_user_id' => 'csrf-positive-subject',
        'provider_email' => 'positive@example.com',
    ]);

    $this->post(route('security.google.unlink'), ['current_password' => 'password', '_token' => $token])
        ->assertRedirect(route('security.edit'));

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);
});

test('a CSRF token from before the successful mutation cannot replay it', function () {
    galWithRealCsrf($this);
    $user = User::factory()->withGoogleIdentity()->create();
    $obsoleteToken = app('session')->driver()->token();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password', '_token' => $obsoleteToken])
        ->assertRedirect(route('security.edit'));

    expect($user->fresh()->auth_session_version)->toBe(1);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->post(route('security.google.unlink'), ['current_password' => 'password', '_token' => $obsoleteToken])
        ->assertStatus(419);

    expect($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);

    $this->post(route('security.google.unlink'), ['current_password' => 'password', '_token' => app('session')->driver()->token()])
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_unlink');
    expect($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);
});
