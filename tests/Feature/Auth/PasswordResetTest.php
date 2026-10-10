<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
    config(['session.driver' => 'database']);
});

test('successful reset explains global login requirements while preserving native browser and JSON response shapes', function (bool $json) {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $input = ['email' => $user->email, 'token' => $token, 'password' => 'reset-password', 'password_confirmation' => 'reset-password'];

    if ($json) {
        $this->postJson(route('password.update'), $input)->assertOk()
            ->assertExactJson(['message' => 'Password reset. Please log in again on all devices.']);
    } else {
        $this->post(route('password.update'), $input)->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Password reset. Please log in again on all devices.');
    }

    expect(Hash::check('reset-password', $user->fresh()->password))->toBeTrue();
    expect(Password::tokenExists($user->fresh(), $token))->toBeFalse();
})->with(['browser' => [false], 'JSON' => [true]]);

function passwordResetTokenFor(User $user): string
{
    $token = null;

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk();
});

test('sends a reset notification and returns the generic response for a local-password user', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->post(route('password.email'), ['email' => $user->email]);

    $response
        ->assertRedirect()
        ->assertSessionHas('status', 'If an account can use password recovery, we sent a reset link.');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('returns the same generic response for an unknown email as for a local-password user', function () {
    Notification::fake();

    $user = User::factory()->create();

    $knownResponse = $this->post(route('password.email'), ['email' => $user->email]);
    $knownStatus = $knownResponse->getSession()->get('status');

    $unknownEmail = 'unknown@example.com';
    $unknownResponse = $this->post(route('password.email'), ['email' => $unknownEmail]);
    $unknownStatus = $unknownResponse->getSession()->get('status');

    $knownResponse->assertRedirect();
    $unknownResponse->assertRedirect();
    expect($knownStatus)->toBe($unknownStatus);
    Notification::assertSentTo($user, ResetPassword::class);
    $this->assertDatabaseMissing('users', ['email' => $unknownEmail]);
});

test('does not send a reset notification for an unknown email', function () {
    Notification::fake();

    $unknownEmail = 'unknown@example.com';

    $this->post(route('password.email'), ['email' => $unknownEmail])
        ->assertRedirect()
        ->assertSessionHas('status', 'If an account can use password recovery, we sent a reset link.');

    Notification::assertNothingSent();
    $this->assertDatabaseMissing('users', ['email' => $unknownEmail]);
});

test('rejects an invalid email without sending a reset notification', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'not-an-email'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

test('does not send a reset notification or create a password for a Google-only user', function () {
    Notification::fake();

    $user = User::factory()->googleOnly()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect()
        ->assertSessionHas('status', 'If an account can use password recovery, we sent a reset link.');

    Notification::assertNothingSent();
    expect($user->fresh()->password)->toBeNull();
});

test('throttles repeated reset-link requests without changing the generic response', function () {
    Notification::fake();

    $user = User::factory()->create();

    $firstResponse = $this->post(route('password.email'), ['email' => $user->email]);
    $firstStatus = $firstResponse->getSession()->get('status');

    $secondResponse = $this->post(route('password.email'), ['email' => $user->email]);
    $secondStatus = $secondResponse->getSession()->get('status');

    $firstResponse->assertRedirect();
    $secondResponse->assertRedirect();
    expect($firstStatus)->toBe($secondStatus);
    Notification::assertSentToOnce($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $response = $this->get(route('password.reset', passwordResetTokenFor($user)));

    $response->assertOk();
});

test('resets a password with a valid token and does not expose credentials in the response', function () {
    Notification::fake();

    $oldPassword = 'old-password-123';
    $newPassword = 'new-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $this->post(route('password.email'), ['email' => $user->email]);
    $token = passwordResetTokenFor($user);

    $response = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $user = $user->fresh();

    expect(Hash::check($newPassword, (string) $user->password))->toBeTrue();
    expect(Hash::check($oldPassword, (string) $user->password))->toBeFalse();
    expect($user->password)->not->toBe($newPassword);
    expect((string) $response->getContent())
        ->not->toContain($token)
        ->not->toContain($newPassword)
        ->not->toContain((string) $user->password);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
});

test('does not reset a password with an invalid token', function () {
    $oldPassword = 'old-password-123';
    $newPassword = 'new-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ]);

    $response->assertSessionHasErrors('email');
    expect(Hash::check($oldPassword, (string) $user->fresh()->password))->toBeTrue();
    expect(Hash::check($newPassword, (string) $user->fresh()->password))->toBeFalse();
});

test('does not reset a password with an expired token', function () {
    Notification::fake();

    $oldPassword = 'old-password-123';
    $newPassword = 'new-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $this->freezeTime();

    $this->post(route('password.email'), ['email' => $user->email]);
    $token = passwordResetTokenFor($user);

    $this->travel(61)->minutes();

    $response = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ]);

    $response->assertSessionHasErrors('email');
    expect(Hash::check($oldPassword, (string) $user->fresh()->password))->toBeTrue();
    expect(Hash::check($newPassword, (string) $user->fresh()->password))->toBeFalse();

    $this->travelBack();
});

test('does not reset a password when confirmation does not match', function () {
    Notification::fake();

    $oldPassword = 'old-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $this->post(route('password.email'), ['email' => $user->email]);

    $response = $this->post(route('password.update'), [
        'token' => passwordResetTokenFor($user),
        'email' => $user->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'different-password-123',
    ]);

    $response->assertSessionHasErrors('password');
    expect(Hash::check($oldPassword, (string) $user->fresh()->password))->toBeTrue();
});

test('does not reset a password that fails the shared password policy', function () {
    Notification::fake();

    $oldPassword = 'old-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $this->post(route('password.email'), ['email' => $user->email]);

    $response = $this->post(route('password.update'), [
        'token' => passwordResetTokenFor($user),
        'email' => $user->email,
        'password' => 'short',
        'password_confirmation' => 'short',
    ]);

    $response->assertSessionHasErrors('password');
    expect(Hash::check($oldPassword, (string) $user->fresh()->password))->toBeTrue();
});

test('does not allow a successful reset token to be reused', function () {
    Notification::fake();

    $firstPassword = 'first-password-123';
    $secondPassword = 'second-password-123';
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $token = passwordResetTokenFor($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $firstPassword,
        'password_confirmation' => $firstPassword,
    ])->assertRedirect(route('login'));

    $response = $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $secondPassword,
        'password_confirmation' => $secondPassword,
    ]);

    $response->assertSessionHasErrors('email');
    expect(Hash::check($firstPassword, (string) $user->fresh()->password))->toBeTrue();
    expect(Hash::check($secondPassword, (string) $user->fresh()->password))->toBeFalse();
});

test('accepts the new password and rejects the old password after a reset', function () {
    Notification::fake();

    $oldPassword = 'old-password-123';
    $newPassword = 'new-password-123';
    $user = User::factory()->create(['password' => Hash::make($oldPassword)]);

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.update'), [
        'token' => passwordResetTokenFor($user),
        'email' => $user->email,
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ])->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => $oldPassword,
    ]);

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => $newPassword,
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('recovery GET exposes generic status and preserves the selected entry', function () {
    Notification::fake();
    $this->get(route('login.member'));
    $this->from(route('password.request'))->followingRedirects()->post(route('password.email'), ['email' => 'unknown@example.com'])
        ->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password')
            ->where('status', 'If an account can use password recovery, we sent a reset link.')
            ->where('authenticationEntry', 'member'));
    Notification::assertNothingSent();
});

test('tokened reset renders actual email and rules without a fabricated email', function (bool $includeEmail) {
    Notification::fake();
    $user = User::factory()->create();
    $this->post(route('password.email'), ['email' => $user->email]);
    $token = passwordResetTokenFor($user);
    $response = $this->get(route('password.reset', array_filter(['token' => $token, 'email' => $includeEmail ? $user->email : null])));
    $response->assertInertia(fn (Assert $page) => $page->component('auth/reset-password')
        ->where('email', $includeEmail ? $user->email : '')->has('token')
        ->where('passwordRules', fn ($rules) => is_string($rules) && $rules !== ''));
    expect(hash_equals($token, $response->viewData('page')['props']['token']))->toBeTrue();
})->with(['email provided' => [true], 'email absent' => [false]]);

test('reset rejects a token for a different email or an absent token', function (bool $missing) {
    Notification::fake();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->post(route('password.email'), ['email' => $user->email]);
    $this->post(route('password.update'), [
        'token' => $missing ? '' : passwordResetTokenFor($user),
        'email' => $other->email, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
    ])->assertSessionHasErrors($missing ? 'token' : 'email');
    expect(Hash::check('password', (string) $user->fresh()->password))->toBeTrue();
    expect(Hash::check('password', (string) $other->fresh()->password))->toBeTrue();
})->with(['mismatched email' => [false], 'missing token' => [true]]);
