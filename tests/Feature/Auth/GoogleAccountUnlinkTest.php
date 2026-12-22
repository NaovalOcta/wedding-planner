<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Mail\GoogleAccountConnectionChangedMail;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    Mail::fake();
});

function galSessionWithProof(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'payload' => base64_encode(json_encode([
            Auth::guard('web')->getName() => $user->id,
            '_token' => Str::random(40),
            TrackAuthSessionVersion::SESSION_KEY => ['user_id' => $user->id, 'version' => (int) $user->auth_session_version],
        ], JSON_THROW_ON_ERROR)),
        'last_activity' => time(),
    ]);
}

function galUnlinkClient(TestCase $test, string $session, string $route, array $input = []): TestResponse
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    app('redirect')->setSession(app('session')->driver());
    $test->withCookie(config('session.cookie'), $session);

    return $test->post(route($route), $input);
}

test('Google-only accounts cannot unlink before setting a local password', function () {
    $user = User::factory()->googleOnly()->create();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertForbidden();

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->fresh()->auth_session_version)->toBe(0);
    Mail::assertNothingSent();
});

test('Unlink requires the correct current password', function (string $password) {
    $user = User::factory()->withGoogleIdentity()->create();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => $password])
        ->assertSessionHasErrors('current_password');

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->fresh()->auth_session_version)->toBe(0);
    Mail::assertNothingSent();
})->with(['wrong password' => ['wrong-password'], 'missing password' => ['']]);

test('correct Unlink removes only the own Google identity and keeps the same user usable by password', function () {
    $user = User::factory()->withGoogleIdentity()->create(['email' => 'local.owner@example.com']);
    $identityId = $user->authenticationIdentities()->sole()->id;
    $oldRemember = $user->remember_token;
    $otherUser = User::factory()->create();
    $otherSession = Str::random(40);
    $siblingSession = Str::random(40);
    DB::table('sessions')->insert([
        ['id' => $otherSession, 'user_id' => $otherUser->id, 'payload' => '', 'last_activity' => time()],
        ['id' => $siblingSession, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
    ]);
    $initiatingSession = app('session')->driver()->getId();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));

    $user->refresh();

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->auth_session_version)->toBe(1)
        ->and($user->remember_token)->not->toBe($oldRemember)
        ->and($user->password)->not->toBeNull()
        ->and(DB::table('sessions')->where('id', $siblingSession)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $otherSession)->exists())->toBeTrue()
        ->and(app('session')->driver()->getId())->not->toBe($initiatingSession)
        ->and(TrackAuthSessionVersion::read(request()))->toBe(['user_id' => $user->id, 'version' => 1]);

    Mail::assertSent(GoogleAccountConnectionChangedMail::class, function (GoogleAccountConnectionChangedMail $mail): bool {
        return $mail->hasTo('local.owner@example.com') && $mail->action === 'unlinked';
    });
    Mail::assertSentCount(1);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
});

test('a repeated Unlink is a no-op failure without another epoch increment or notice', function () {
    $user = User::factory()->withGoogleIdentity()->create();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $this->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('google_unlink');

    expect($user->fresh()->auth_session_version)->toBe(1)
        ->and($user->authenticationIdentities()->count())->toBe(0);
    Mail::assertSentCount(1);
});

test('a stale session cannot unlink after another device already committed', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $sessionA = Str::random(40);
    $sessionB = Str::random(40);
    galSessionWithProof($user, $sessionA);
    galSessionWithProof($user, $sessionB);

    galUnlinkClient($this, $sessionA, 'security.google.unlink', ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));

    expect($user->fresh()->auth_session_version)->toBe(1);

    galUnlinkClient($this, $sessionB, 'security.google.unlink', ['current_password' => 'password'])
        ->assertRedirect(route('login.owner'));

    expect($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);
});

test('a failed Unlink rolls back identity epoch remember token and sessions', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->sole();
    $remember = $user->remember_token;
    $sessionB = Str::random(40);
    DB::table('sessions')->insert(['id' => $sessionB, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->withoutExceptionHandling();
    User::saving(static fn (): false => false);

    expect(fn () => $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password']))
        ->toThrow(RuntimeException::class);
    $this->withExceptionHandling();

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->authenticationIdentities()->sole()->id)->toBe($identity->id)
        ->and($user->fresh()->auth_session_version)->toBe(0)
        ->and($user->fresh()->remember_token)->toBe($remember)
        ->and(DB::table('sessions')->where('id', $sessionB)->exists())->toBeTrue();
    Mail::assertNothingSent();
});

test('a fresh Google login after Unlink may register a new distinct user when the email is free', function () {
    $user = User::factory()->withGoogleIdentity()->create(['email' => 'local.owner@example.com']);
    $subject = $user->authenticationIdentities()->sole()->provider_user_id;

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    $newUser = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $subject,
        'email' => 'free.google@example.com',
        'email_verified' => true,
    ]));

    expect($newUser->id)->not->toBe($user->id)
        ->and($newUser->authenticationIdentities()->sole()->provider_user_id)->toBe($subject)
        ->and($user->fresh()->authenticationIdentities()->count())->toBe(0);
});

test('a fresh Google login after Unlink rejects an existing local email instead of reattaching', function () {
    $user = User::factory()->withGoogleIdentity()->create(['email' => 'local.owner@example.com']);
    $subject = $user->authenticationIdentities()->sole()->provider_user_id;

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());

    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $subject,
        'email' => 'local.owner@example.com',
        'email_verified' => true,
    ])))->toThrow(ValidationException::class);

    expect($user->fresh()->authenticationIdentities()->count())->toBe(0)
        ->and(User::query()->where('email', 'local.owner@example.com')->count())->toBe(1);
});

test('Unlink becomes available after the existing first-password flow has completed', function () {
    $user = User::factory()->googleOnly()->create();
    $user->forceFill(['password' => Hash::make('first-password')])->save();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'first-password'])
        ->assertRedirect(route('security.edit'));

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(1);
    Mail::assertSentCount(1);
});
