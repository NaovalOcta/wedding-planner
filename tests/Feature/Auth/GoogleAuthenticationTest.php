<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;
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
