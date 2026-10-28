<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

test('creates a verified Google-first user without a local password', function () {
    $user = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => 'google-subject',
        'email' => 'google@example.com',
        'email_verified' => true,
    ]));

    expect($user->password)->toBeNull();
    expect($user->phone_number)->toBeNull();
    expect($user->hasVerifiedEmail())->toBeTrue();
    $this->assertDatabaseHas('user_authentication_identities', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-subject']);
});

test('does not automatically link a Google identity to a matching local email', function () {
    $existing = User::factory()->create(['email' => 'existing@example.com']);

    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => 'new-subject',
        'email' => $existing->email,
        'email_verified' => true,
    ])))->toThrow(ValidationException::class);

    $this->assertDatabaseMissing('user_authentication_identities', ['provider_user_id' => 'new-subject']);
});

test('Google registration inherits the selected entry without creating wedding access', function (string $entry, bool $canonicalRedirect) {
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
        'id' => 'new-google-subject', 'email' => 'google@example.com', 'email_verified' => true,
    ]));
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);
    if ($canonicalRedirect) {
        $login = $this->get(route('login'))->assertRedirect(route('login.owner'));
        $this->get($login->headers->get('Location'))->assertOk();
    } else {
        $this->get(route('login.'.$entry));
    }
    $this->get(route('register'))->assertSessionHas('authentication_entry.pending.entry', $entry);
    $this->get(route('auth.google.redirect'))->assertRedirect();
    $this->get(route('auth.google.callback'))->assertRedirect(route($entry === 'owner' ? 'weddings.onboarding.create' : 'dashboard'))
        ->assertSessionHas('authentication_entry.handoff.entry', $entry)
        ->assertSessionHas('authentication_entry.navigation.entry', $entry)->assertSessionMissing('authentication_entry.pending');
    $user = User::query()->where('email', 'google@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeTrue();
    expect($user->password)->toBeNull();
    $this->assertDatabaseCount('wedding_members', 0);
    $this->assertDatabaseCount('weddings', 0);
})->with([
    'owner' => ['owner', false],
    'member' => ['member', false],
    'canonical owner redirect' => ['owner', true],
]);

test('direct Google login without a validated origin does not fabricate entry', function () {
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/'));
    $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
        'id' => 'direct-subject', 'email' => 'direct@example.com', 'email_verified' => true,
    ]));
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($provider);
    $this->get(route('auth.google.redirect', ['entry' => 'owner']));
    $this->get(route('auth.google.callback', ['entry' => 'member']))->assertRedirect(route('dashboard'))
        ->assertSessionMissing('authentication_entry.pending')->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionMissing('authentication_entry.navigation');
    $this->assertAuthenticated();
});

test('stateful Google callback rejects missing or mismatched state and retains member origin', function (bool $missing) {
    config(['services.google' => ['client_id' => 'test-client', 'client_secret' => 'test-secret', 'redirect' => route('auth.google.callback')]]);
    $this->get(route('login.member'));
    $this->get(route('auth.google.redirect'))->assertRedirect()->assertSessionHas('state');
    $this->get(route('auth.google.callback', $missing ? [] : ['state' => 'mismatched-state']))
        ->assertRedirect(route('login.member'))->assertSessionHasErrors('email')
        ->assertSessionHas('authentication_entry.pending.entry', 'member')->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionMissing('authentication_entry.navigation');
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
})->with(['missing state' => [true], 'mismatched state' => [false]]);

test('sensitive Google failure returns to the account boundary and keeps its pending entry', function () {
    $user = User::factory()->googleOnly()->deactivatedAt()->create();
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->once()->andThrow(new RuntimeException('Provider detail'));
    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    $this->actingAs($user)->withSession([
        'google_auth_intent' => 'sensitive', 'google_sensitive_pending_user_id' => $user->id,
        'authentication_entry.pending' => ['entry' => 'member', 'user_id' => $user->id],
    ])->get(route('auth.google.callback'))->assertRedirect(route('account.reactivate.show'))
        ->assertSessionHasErrors(['account' => 'Google authentication could not be completed.'])
        ->assertSessionHas('authentication_entry.pending.entry', 'member')
        ->assertSessionMissing('google_auth_intent')->assertSessionMissing('google_sensitive_pending_user_id');
    $this->assertAuthenticatedAs($user);
});

test('Google subject validation rejects missing or non-string provider identity without creating accounts', function (mixed $subject) {
    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $subject, 'email' => 'google@example.com', 'email_verified' => true,
    ])))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('user_authentication_identities', 0);
})->with(['missing' => [null], 'empty' => [''], 'numeric subject' => [123]]);

test('sensitive Google confirmation refuses unlinked or non-string subjects and unverified provider email', function (string $failure) {
    $user = User::factory()->googleOnly()->deactivatedAt()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();
    if ($failure === 'numeric subject') {
        $identity->update(['provider_user_id' => '123']);
    }
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
        'id' => match ($failure) {
            'unverified email' => $identity->provider_user_id,
            'numeric subject' => 123,
            default => 'new-unlinked-subject',
        },
        'email' => 'new-unlinked@example.com', 'email_verified' => $failure !== 'unverified email',
    ]));
    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

    $this->actingAs($user)->withSession([
        'google_auth_intent' => 'sensitive', 'google_sensitive_pending_user_id' => $user->id,
    ])->get(route('auth.google.callback'))->assertRedirect(route('account.reactivate.show'))
        ->assertSessionHasErrors('account')->assertSessionMissing('google_sensitive_confirmation_user_id');

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('user_authentication_identities', 1);
    $this->assertAuthenticatedAs($user);
})->with(['unlinked subject', 'unverified email', 'numeric subject']);

test('Google identity requires provider verified email', function () {
    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => 'unverified-subject', 'email' => 'google@example.com', 'email_verified' => false,
    ])))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('user_authentication_identities', 0);
});

test('sensitive Google confirmation cannot recreate an account deleted after its linked identity check', function () {
    $user = User::factory()->googleOnly()->deactivatedAt()->create();
    $subject = $user->authenticationIdentities()->firstOrFail()->provider_user_id;
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->once()->andReturn(GoogleUser::fake([
        'id' => $subject, 'email' => $user->email, 'email_verified' => true,
    ]));
    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    $deleted = false;
    DB::listen(static function (QueryExecuted $query) use ($user, &$deleted): void {
        if (! $deleted && str_contains($query->sql, 'user_authentication_identities')
            && (str_contains($query->sql, 'select exists') || str_starts_with($query->sql, 'select `provider_user_id`'))) {
            $deleted = true;
            DB::table('user_authentication_identities')->where('user_id', $user->id)->delete();
            User::query()->whereKey($user->id)->delete();
        }
    });

    $this->actingAs($user)->withSession([
        'google_auth_intent' => 'sensitive', 'google_sensitive_pending_user_id' => $user->id,
    ])->get(route('auth.google.callback'))->assertRedirect(route('account.reactivate.show'));

    expect($deleted)->toBeTrue();
    $this->assertModelMissing($user);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('user_authentication_identities', 0);
});
