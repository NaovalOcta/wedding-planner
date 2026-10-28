<?php

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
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

test('registration retry binds the selected entry to the new unverified user', function (string $route, string $entry) {
    Notification::fake();
    $response = $this->get(route($route));
    if ($route === 'login') {
        $response->assertRedirect(route('login.owner'));
        $this->get($response->headers->get('Location'))->assertOk();
    }
    $this->get(route('register'))->assertOk();
    $this->from(route('register'))->post(route('register.store'), [])->assertSessionHasErrors(['name', 'email', 'phone_number', 'password'])
        ->assertSessionHas('authentication_entry.pending.entry', $entry);
    $this->get(route('register'))->assertInertia(fn (Assert $page) => $page->where('authenticationEntry', $entry));

    $this->post(route('register.store'), [
        'name' => 'New User', 'email' => 'new@example.com', 'phone_number' => '08123456789',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertRedirect(route('verification.notice'))->assertSessionHas('authentication_entry.pending.entry', $entry)
        ->assertSessionMissing('authentication_entry.handoff');

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect(session('authentication_entry.pending.user_id'))->toBe($user->id);
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
    $this->assertDatabaseCount('wedding_members', 0);
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);
    $this->get($url)->assertRedirect(route($entry === 'owner' ? 'weddings.onboarding.create' : 'dashboard').'?verified=1')
        ->assertSessionHas('authentication_entry.handoff.entry', $entry)
        ->assertSessionHas('authentication_entry.handoff.user_id', $user->id)
        ->assertSessionHas('authentication_entry.navigation', ['entry' => $entry, 'user_id' => $user->id])
        ->assertSessionMissing('authentication_entry.pending');
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertDatabaseCount('weddings', 0);
})->with([
    'owner' => ['login.owner', 'owner'],
    'member' => ['login.member', 'member'],
    'canonical owner redirect' => ['login', 'owner'],
]);

test('registration rejects invalid fields without creating an account', function (array $override, string $error) {
    Notification::fake();
    $this->post(route('register.store'), array_replace([
        'name' => 'New User', 'email' => 'new@example.com', 'phone_number' => '08123456789',
        'password' => 'password', 'password_confirmation' => 'password',
    ], $override))->assertSessionHasErrors($error);
    $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    Notification::assertNothingSent();
})->with([
    'missing name' => [['name' => ''], 'name'], 'invalid email' => [['email' => 'invalid'], 'email'],
    'invalid phone type' => [['phone_number' => []], 'phone_number'],
    'long phone' => [['phone_number' => str_repeat('1', 256)], 'phone_number'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'confirmation mismatch' => [['password_confirmation' => 'different'], 'password'],
]);

test('registration rejects an existing email and preserves member retry context', function () {
    $user = User::factory()->create();
    $this->get(route('login.member'));
    $this->post(route('register.store'), [
        'name' => 'New User', 'email' => $user->email, 'phone_number' => '08123456789',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('email')->assertSessionHas('authentication_entry.pending.entry', 'member');
    $this->assertDatabaseCount('users', 1);
    $this->assertGuest();
});
