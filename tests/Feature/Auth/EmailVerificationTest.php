<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
});

test('email verification screen can be rendered', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    $response->assertOk();
});

test('email can be verified', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
});

test('email is not verified with invalid hash', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')],
    );

    $this->actingAs($user)->get($verificationUrl);

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('email is not verified with invalid user id', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => 123, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl);

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('verified user is redirected to dashboard from verification prompt', function () {
    $user = User::factory()->create();

    Event::fake();

    $response = $this->actingAs($user)->get(route('verification.notice'));

    Event::assertNotDispatched(Verified::class);
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('already verified user visiting verification link is redirected without firing event again', function () {
    $user = User::factory()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)->get($verificationUrl)
        ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

    Event::assertNotDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('all already verified branches promote matching context without consuming it', function (string $entry, string $branch, bool $json) {
    $user = User::factory()->create();
    Event::fake([Verified::class]);
    Notification::fake();
    $this->actingAs($user)->withSession(['authentication_entry.pending' => ['entry' => $entry, 'user_id' => $user->id]]);
    $url = $branch === 'signed' ? URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]) : route($branch === 'notice' ? 'verification.notice' : 'verification.send');
    $response = match (true) {
        $branch === 'resend' && $json => $this->postJson($url),
        $branch === 'resend' => $this->post($url),
        $json => $this->getJson($url),
        default => $this->get($url),
    };
    if ($json) {
        $response->assertNoContent();
    } else {
        $response->assertRedirect(route($entry === 'owner' ? 'weddings.onboarding.create' : 'dashboard').($branch === 'signed' ? '?verified=1' : ''));
    }
    $response->assertSessionHas('authentication_entry.handoff', ['entry' => $entry, 'user_id' => $user->id])
        ->assertSessionMissing('authentication_entry.pending');
    Event::assertNotDispatched(Verified::class);
    Notification::assertNothingSent();
})->with(['owner', 'member'])->with(['notice', 'resend', 'signed'])->with([false, true]);

test('verification rejects expired or invalid signatures without promoting context', function (bool $expired) {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', $expired ? now()->subMinute() : now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);
    if (! $expired) {
        $url .= 'invalid';
    }
    $this->actingAs($user)->withSession(['authentication_entry.pending' => ['entry' => 'member', 'user_id' => $user->id]])
        ->get($url)->assertForbidden()->assertSessionMissing('authentication_entry.handoff');
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->with(['expired' => [true], 'tampered signature' => [false]]);

test('verification ignores unsafe intended targets and discards mismatched context', function (string $intended) {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user)->withSession([
        'authentication_entry.pending' => ['entry' => 'owner', 'user_id' => $other->id],
        'url.intended' => $intended,
    ])->get(route('verification.notice'))->assertRedirect(route('dashboard'))
        ->assertSessionMissing('authentication_entry.pending')->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionMissing('url.intended');
})->with(['external' => ['https://example.com/'], 'missing' => ['/missing'], 'deprecated' => ['/role-selection'], 'wrong boundary' => ['/settings/account/permanent-deletion']]);
