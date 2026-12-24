<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Two\User as GoogleUser;

test('guests cannot view the profile page', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login.owner'));
});

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('guests cannot update profile information', function () {
    $this->patch(route('profile.update'), [])->assertRedirect(route('login.owner'));
});

test('profile update rejects missing and invalid profile fields', function (array $input, array $errors) {
    $user = User::factory()->create();
    $originalName = $user->name;
    $originalPhone = $user->phone_number;

    $this->actingAs($user)->patch(route('profile.update'), $input)
        ->assertSessionHasErrors($errors);

    expect($user->fresh()->name)->toBe($originalName);
    expect($user->fresh()->phone_number)->toBe($originalPhone);
})->with([
    'required fields' => [[], ['name', 'email']],
    'invalid types' => [['name' => ['invalid'], 'email' => ['invalid'], 'phone_number' => 123], ['name', 'email', 'phone_number']],
    'oversized fields' => [['name' => str_repeat('n', 256), 'email' => 'valid@example.com', 'phone_number' => str_repeat('1', 256)], ['name', 'phone_number']],
]);

test('a profile email change requires reverification without changing the authenticated account', function () {
    Notification::fake();
    $user = User::factory()->create();
    $originalId = $user->id;

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'changed@example.com',
    ])->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('profile.edit'))->assertOk();
    expect($user->fresh()->id)->toBe($originalId);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('a Google identity still resolves the same unverified account after its profile email changes', function () {
    Notification::fake();
    $user = User::factory()->googleOnly()->create();
    $oldEmail = $user->email;
    $identity = $user->authenticationIdentities()->firstOrFail();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'changed-google@example.com',
    ])->assertRedirect(route('profile.edit'));

    $resolvedUser = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
        'id' => $identity->provider_user_id,
        'email' => $oldEmail,
        'email_verified' => true,
    ]));

    expect($resolvedUser->id)->toBe($user->id);
    expect($resolvedUser->email)->toBe('changed-google@example.com');
    expect($resolvedUser->hasVerifiedEmail())->toBeFalse();
    expect($resolvedUser->password)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('deactivated accounts cannot read or mutate normal settings', function (string $method, string $route) {
    $user = User::factory()->deactivatedAt()->create();
    $originalName = $user->name;
    $originalPassword = $user->password;

    $this->actingAs($user)->{$method}(route($route), [])
        ->assertRedirect(route('account.reactivate.show'));

    expect($user->fresh()->name)->toBe($originalName);
    expect($user->fresh()->password)->toBe($originalPassword);
    expect($user->fresh()->profile_photo)->toBeNull();
})->with([
    'profile read' => ['get', 'profile.edit'],
    'profile update' => ['patch', 'profile.update'],
    'photo upload' => ['put', 'profile-photo.update'],
    'photo removal' => ['delete', 'profile-photo.destroy'],
    'security read' => ['get', 'security.edit'],
    'password change' => ['put', 'user-password.update'],
    'local password creation' => ['post', 'user-password.store'],
]);

test('profile page exposes only the authenticated user safe profile data', function () {
    $user = User::factory()->create([
        'name' => 'Profile Owner',
        'phone_number' => '+62 812 0000 0000',
        'profile_photo' => 'profile-photos/profile-owner.jpg',
    ]);
    $otherUser = User::factory()->create(['name' => 'Other User']);

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->where('profile.name', 'Profile Owner')
            ->where('profile.email', $user->email)
            ->where('profile.phone_number', '+62 812 0000 0000')
            ->where('profile.has_local_password', true)
            ->missing('profile.password')
            ->missing('profile.remember_token')
            ->missing('profile.two_factor_secret')
            ->missing('profile.two_factor_recovery_codes')
            ->missing('profile.provider_credential')
            ->where('profile.name', fn (string $name): bool => $name !== $otherUser->name),
        );
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
    Notification::assertNotSentTo($user, VerifyEmail::class);
});

test('profile update allows a phone number to be added and cleared', function () {
    $user = User::factory()->create(['phone_number' => null]);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => '+62 812 0000 0000',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->phone_number)->toBe('+62 812 0000 0000');

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->phone_number)->toBeNull();
});

test('profile update rejects invalid and duplicate email addresses', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'not-an-email',
            'phone_number' => $user->phone_number,
        ])
        ->assertSessionHasErrors('email');

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $otherUser->email,
            'phone_number' => $user->phone_number,
        ])
        ->assertSessionHasErrors('email');

    expect($user->fresh()->email)->not->toBe($otherUser->email);
});

test('a changed email is marked unverified and receives a verification notification', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new-email@example.com',
            'phone_number' => $user->phone_number,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email)->toBe('new-email@example.com');
    expect($user->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification, array $channels) use ($user): bool {
        return $user->email === 'new-email@example.com' && $channels === ['mail'];
    });
});

test('a failed profile save does not send a verification notification', function () {
    Notification::fake();

    $user = User::factory()->create();
    $originalEmail = $user->email;

    User::saving(static fn (): false => false);

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'not-saved@example.com',
        'phone_number' => $user->phone_number,
    ]))->toThrow(RuntimeException::class);

    expect($user->fresh()->email)->toBe($originalEmail);
    Notification::assertNothingSent();
});

test('a verification dispatch failure leaves the changed email unverified and permits a resend', function () {
    Exceptions::fake();
    $user = User::factory()->create();
    Notification::shouldReceive('send')->once()
        ->withArgs(fn (User $recipient, VerifyEmail $notification): bool => $recipient->is($user)
            && $recipient->email === 'dispatch-failed@example.com')
        ->andThrow(new RuntimeException('Verification dispatch failed.'));

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'dispatch-failed@example.com',
    ])->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', [
            'type' => 'warning',
            'message' => 'Email updated but verification could not be sent. Please resend the verification email.',
        ]);

    expect($user->fresh()->email)->toBe('dispatch-failed@example.com');
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    Exceptions::assertReported(RuntimeException::class);

    Notification::fake();

    $this->post(route('verification.send'))
        ->assertRedirect()
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification, array $channels): bool => $channels === ['mail']);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('profile update ignores unexpected sensitive fields', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $originalPassword = $user->password;

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Updated User',
            'email' => $user->email,
            'phone_number' => '+62 812 0000 0000',
            'user_id' => $otherUser->id,
            'password' => 'unexpected-password',
            'account_status' => 'deactivated',
            'deactivated_at' => now()->toDateTimeString(),
            'profile_photo' => 'arbitrary/path.jpg',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh())
        ->name->toBe('Updated User')
        ->phone_number->toBe('+62 812 0000 0000')
        ->password->toBe($originalPassword)
        ->profile_photo->toBeNull();
    expect($otherUser->fresh()->name)->toBe($otherUser->name);
});

test('user can deactivate their account instead of directly deleting it', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->post(route('account.deactivate'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($user->fresh()->account_status->value)->toBe('deactivated');
});

test('correct password must be provided to deactivate account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->post(route('account.deactivate'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->account_status->value)->toBe('active');
});

test('Google-only deactivation requires confirmation for the authenticated identity', function () {
    $user = User::factory()->googleOnly()->create();
    $otherUser = User::factory()->googleOnly()->create();

    $this->actingAs($user)->post(route('account.deactivate'), [])->assertSessionHasErrors('account');
    $this->withSession(['google_sensitive_confirmation_user_id' => $otherUser->id])
        ->post(route('account.deactivate'), [])->assertSessionHasErrors('account');

    expect($user->fresh()->account_status->value)->toBe('active');

    $this->withSession([
        'google_sensitive_confirmation_user_id' => $user->id,
        'authentication_entry.pending' => ['entry' => 'member', 'user_id' => $user->id],
    ])->post(route('account.deactivate'), ['user_id' => $otherUser->id])
        ->assertRedirect(route('login'))
        ->assertSessionMissing('google_sensitive_confirmation_user_id')
        ->assertSessionMissing('authentication_entry.pending');

    $this->assertGuest();
    expect($user->fresh()->account_status->value)->toBe('deactivated');
    expect($otherUser->fresh()->account_status->value)->toBe('active');
});

test('permanent account deletion rejects an account that is still within its reactivation period', function () {
    $user = User::factory()->deactivatedAt(now()->subDay())->create();

    $this->actingAs($user)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password',
        'confirm_permanent_deletion' => true,
    ])->assertForbidden();

    $this->assertModelExists($user);
});

test('permanent account deletion requires explicit confirmation and the correct local password', function (array $input, string $error) {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();

    $this->actingAs($user)->delete(route('account.permanent-deletion.destroy'), $input)
        ->assertSessionHasErrors($error);

    $this->assertModelExists($user);
})->with([
    'missing deletion confirmation' => [['password' => 'password'], 'confirm_permanent_deletion'],
    'incorrect password' => [['password' => 'incorrect', 'confirm_permanent_deletion' => true], 'password'],
]);

test('Google-only permanent deletion requires matching confirmation and deletes only the authenticated account', function () {
    $user = User::factory()->googleOnly()->deactivatedAt(now()->subDays(31))->create();
    $otherUser = User::factory()->googleOnly()->create();

    $this->actingAs($user)->withSession(['google_sensitive_confirmation_user_id' => $otherUser->id])
        ->delete(route('account.permanent-deletion.destroy'), ['confirm_permanent_deletion' => true])
        ->assertSessionHasErrors('account');

    $this->assertModelExists($user);

    $this->withSession(['google_sensitive_confirmation_user_id' => $user->id])
        ->delete(route('account.permanent-deletion.destroy'), [
            'confirm_permanent_deletion' => true,
            'user_id' => $otherUser->id,
        ])->assertRedirect(route('login'))
        ->assertSessionMissing('google_sensitive_confirmation_user_id');

    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertModelExists($otherUser);
    $this->assertDatabaseMissing('user_authentication_identities', ['user_id' => $user->id]);
});
