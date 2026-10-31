<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database']);
});

function firstPasswordProofFor(User $user, TestCase $test): array
{
    $test->withCookie(config('session.cookie'), app('session')->driver()->getId());

    return ['first_local_password_proof' => [
        'user_id' => $user->id,
        'subject' => $user->authenticationIdentities()->where('provider', 'google')->value('provider_user_id'),
        'session' => hash('sha256', app('session')->driver()->getId()),
        'operation' => 'first_local_password',
        'expires_at' => now()->addMinutes(5)->timestamp,
    ]];
}

test('guests cannot change or add a local password', function () {
    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('login.owner'));

    $this->post(route('user-password.store'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('login.owner'));
});

test('unverified users cannot change or add a local password', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($user)
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect(route('verification.notice'));
});

test('security page is displayed', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false),
        );
});

test('local-password users can view security without password confirmation', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->create();

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertOk();
});

test('security page renders without two factor when feature is disabled', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->has('passwordRules')
            ->missing('canManageTwoFactor')
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation'),
        );
});

test('Google-only users can access security before adding their first local password', function () {
    $user = User::factory()->googleOnly()->create();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/security')
            ->where('hasLocalPassword', false)->where('canSetLocalPassword', true)
            ->where('firstLocalPasswordConfirmationReady', false)->where('status', null));
});

test('security exposes local capability without a first password action', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('hasLocalPassword', true)->where('canSetLocalPassword', false)
        ->where('firstLocalPasswordConfirmationReady', false)
        ->missing('auth.user.password')->missing('auth.user.remember_token'));
});

test('a passwordless account without a linked Google subject cannot add a local password', function (): void {
    $user = User::factory()->googleOnly()->create();
    $user->authenticationIdentities()->delete();

    $this->actingAs($user)->get(route('security.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('hasLocalPassword', false)->where('canSetLocalPassword', false)
        ->where('firstLocalPasswordConfirmationReady', false));
});

test('security reads proof readiness without consuming extending or exposing it', function (string $condition, bool $ready): void {
    $this->freezeTime();
    $user = User::factory()->googleOnly()->create();
    $proof = firstPasswordProofFor($user, $this)['first_local_password_proof'];
    $proof['operation_id'] = 'private-operation-value';
    $proof = match ($condition) {
        'expired' => [...$proof, 'expires_at' => now()->timestamp],
        'other user' => [...$proof, 'user_id' => $user->id + 1],
        'other subject' => [...$proof, 'subject' => 'different-linked-subject'],
        'other session' => [...$proof, 'session' => 'different-session-hash'],
        'other operation' => [...$proof, 'operation' => 'sensitive'],
        'invalid expiry' => [...$proof, 'expires_at' => 'future'],
        'malformed' => ['user_id' => $user->id],
        default => $proof,
    };

    foreach (range(1, 2) as $visit) {
        $this->actingAs($user)->withSession(['first_local_password_proof' => $proof, 'status' => 'Google identity confirmed.'])
            ->get(route('security.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('canSetLocalPassword', true)->where('firstLocalPasswordConfirmationReady', $ready)
            ->where('status', 'Google identity confirmed.')
            ->missing('first_local_password_proof')->missing('first_local_password_pending')
            ->missing('subject')->missing('session')->missing('operation_id')->missing('state_hash')
            ->missing('auth.user.authentication_identities')->missing('auth.user.password'))
            ->assertSessionHas('first_local_password_proof', $proof);
    }
})->with([
    'valid proof' => ['valid', true],
    'expiry boundary' => ['expired', false],
    'different account' => ['other user', false],
    'different Google subject' => ['other subject', false],
    'different session' => ['other session', false],
    'different operation' => ['other operation', false],
    'invalid expiry type' => ['invalid expiry', false],
    'malformed proof' => ['malformed', false],
]);

test('local-password users can view security without a confirmed-password session', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/security'));
});

test('guests cannot view security', function () {
    $this->get(route('security.edit'))->assertRedirect(route('login.owner'));
});

test('password changes ignore a client supplied user identifier', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $otherPassword = $otherUser->password;

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
        'user_id' => $otherUser->id,
    ])->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    expect($otherUser->fresh()->password)->toBe($otherPassword);
    $this->assertGuest();
});

test('repeated password change attempts are throttled without changing the password', function () {
    $user = User::factory()->create();
    $originalPassword = $user->password;

    $this->actingAs($user);

    foreach (range(1, 6) as $attempt) {
        $this->put(route('user-password.update'), [
            'current_password' => 'incorrect-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('current_password');
    }

    $this->put(route('user-password.update'), [])->assertTooManyRequests();

    expect($user->fresh()->password)->toBe($originalPassword);
});

test('a failed password change does not return a success redirect', function () {
    $user = User::factory()->create();
    $originalPassword = $user->password;
    Exceptions::fake();
    User::saving(static fn (): false => false);

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertInternalServerError();

    expect($user->fresh()->password)->toBe($originalPassword);
    Exceptions::assertReported(RuntimeException::class);
});

test('a failed first local password save leaves the Google-only account unchanged', function () {
    $user = User::factory()->googleOnly()->create();
    Exceptions::fake();
    User::saving(static fn (): false => false);

    $this->actingAs($user)
        ->withSession(firstPasswordProofFor($user, $this))
        ->from(route('security.edit'))
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertInternalServerError();

    expect($user->fresh()->password)->toBeNull();
    expect($user->authenticationIdentities()->count())->toBe(1);
    expect(app('session')->get('first_local_password_proof.user_id'))->toBe($user->id);
    Exceptions::assertReported(RuntimeException::class);
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'new-password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('password change rejects a mismatched confirmation and the shared password policy', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'different-password',
        ])
        ->assertSessionHasErrors('password');

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('Google-only users cannot bypass current password verification', function () {
    $user = User::factory()->googleOnly()->create();

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertForbidden();

    expect($user->fresh()->password)->toBeNull();
});

test('an eligible Google-only user can add a local password without losing Google login', function () {
    $user = User::factory()->googleOnly()->create();
    $identity = $user->authenticationIdentities()->firstOrFail();

    $this->actingAs($user)
        ->withSession(firstPasswordProofFor($user, $this))
        ->from(route('security.edit'))
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    $user->refresh();

    expect($user->hasPasswordCapability())->toBeTrue();
    expect(Hash::check('new-password', (string) $user->password))->toBeTrue();
    $this->assertDatabaseHas('user_authentication_identities', [
        'id' => $identity->id,
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => $identity->provider_user_id,
    ]);
    expect(app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $identity->provider_user_id,
        'email' => $user->email,
        'email_verified' => true,
    ]))->id)->toBe($user->id);

    $this->get(route('security.edit'))->assertOk();
    $this->post(route('user-password.store'), [
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ])->assertForbidden();
    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();

    $this->post(route('logout'))->assertRedirect(route('login.owner'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'new-password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('set local password rejects invalid input and ineligible users', function () {
    $googleOnlyUser = User::factory()->googleOnly()->create();

    $this->actingAs($googleOnlyUser)
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'different-password',
        ])
        ->assertSessionHasErrors('password');

    $this->actingAs($googleOnlyUser)
        ->post(route('user-password.store'), [
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors('password');

    $localPasswordUser = User::factory()->create();
    $passwordNullUser = User::factory()->create(['password' => null]);

    $this->actingAs($localPasswordUser)
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertForbidden();

    $this->actingAs($passwordNullUser)
        ->post(route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertForbidden();

    expect($googleOnlyUser->fresh()->password)->toBeNull();
    expect($localPasswordUser->fresh()->hasPasswordCapability())->toBeTrue();
    expect($passwordNullUser->fresh()->password)->toBeNull();
});
