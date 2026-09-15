<?php

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register with a phone number and verification notification', function () {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone_number' => '+62 812 0000 0000',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('verification.notice'));
    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'phone_number' => '+62 812 0000 0000',
        'account_status' => AccountStatus::Active->value,
        'email_verified_at' => null,
    ]);
    expect(Hash::check('password', (string) User::query()->where('email', 'test@example.com')->value('password')))->toBeTrue();
    Notification::assertSentTo(User::query()->where('email', 'test@example.com')->firstOrFail(), VerifyEmail::class);
});

test('phone number is required for registration', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('phone_number');

    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});
