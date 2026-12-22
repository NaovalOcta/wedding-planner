<?php

use App\Actions\Auth\RevokeOtherAccountSessions;
use App\Actions\Auth\SendGoogleAccountConnectionNotice;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Mail\GoogleAccountConnectionChangedMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
});

test('a failed Link commit rolls back identity epoch remember token and sessions', function () {
    $user = User::factory()->create();
    Mail::fake();
    $remember = $user->remember_token;
    $sibling = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $sibling, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
    ]);
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', $state = 'gal-state-rollback');

        return redirect('https://accounts.google.com/');
    });
    $provider->shouldReceive('user')->andReturnUsing(function () {
        request()->session()->pull('state');

        return Laravel\Socialite\Two\User::fake(['id' => 'rollback-subject', 'email' => 'rollback@example.com', 'email_verified' => true]);
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    User::saving(static fn (): bool => false);
    Exceptions::fake();

    $this->actingAs($user)
        ->post(route('security.google.link'), ['current_password' => 'password'])
        ->assertRedirect();
    $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
        ->assertRedirect(route('security.edit'));

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(0)
        ->and($user->fresh()->remember_token)->toBe($remember)
        ->and(DB::table('sessions')->where('id', $sibling)->exists())->toBeTrue();
    Mail::assertNothingSent();
});

test('a notice transport failure keeps the committed Unlink and reports a separate warning', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    Mail::shouldReceive('to')->once()->with($user->email)->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Simulated transport failure.'));
    Log::spy();

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));

    expect($user->authenticationIdentities()->count())->toBe(0)
        ->and($user->fresh()->auth_session_version)->toBe(1);
    Log::shouldHaveReceived('warning')->once();
});

test('an exhausted epoch fails closed without deleting the identity', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $user->forceFill(['auth_session_version' => RevokeOtherAccountSessions::MAX_VERSION])->save();
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    Exceptions::fake();

    $this->actingAs($user)
        ->withSession([TrackAuthSessionVersion::SESSION_KEY => ['user_id' => $user->id, 'version' => RevokeOtherAccountSessions::MAX_VERSION]])
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertInternalServerError();

    expect($user->authenticationIdentities()->count())->toBe(1)
        ->and($user->fresh()->auth_session_version)->toBe(RevokeOtherAccountSessions::MAX_VERSION);
});

test('the notice action renders a safe mailable without provider or session secrets', function () {
    $user = User::factory()->create(['email' => 'local.notice@example.com']);
    $this->freezeTime();
    Mail::fake();

    app(SendGoogleAccountConnectionNotice::class)->handle($user, 'linked');

    Mail::assertSent(GoogleAccountConnectionChangedMail::class, function (GoogleAccountConnectionChangedMail $mail) use ($user): bool {
        $html = $mail->render();

        return $mail->hasTo('local.notice@example.com')
            && $mail->action === 'linked'
            && str_contains($html, 'linked')
            && str_contains($html, 'WIB')
            && ! str_contains($html, 'provider')
            && ! str_contains($html, 'token')
            && ! str_contains($html, $user->password);
    });
});
