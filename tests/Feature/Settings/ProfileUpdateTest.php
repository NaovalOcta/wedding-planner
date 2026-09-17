<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

test('guests cannot view the profile page', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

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
