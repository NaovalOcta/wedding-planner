<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['session.driver' => 'database']);
});

test('Security exposes the exact server-derived Connected Accounts contract', function (string $state) {
    $user = match ($state) {
        'disconnected password' => User::factory()->create(),
        'connected password' => User::factory()->withGoogleIdentity()->create(),
        'connected google-only' => User::factory()->googleOnly()->create(),
        'inconsistent passwordless' => User::factory()->create(['password' => null]),
    };
    if ($state === 'connected password') {
        $user->authenticationIdentities()->sole()->forceFill(['provider_email' => 'linked.google@example.com'])->save();
    }

    $expected = match ($state) {
        'disconnected password' => [false, null, true, false, null],
        'connected password' => [true, 'linked.google@example.com', false, true, null],
        'connected google-only' => [true, null, false, false, 'local_password_required'],
        'inconsistent passwordless' => [false, null, false, false, null],
    };

    $this->actingAs($user)->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->where('connectedAccounts.google.connected', $expected[0])
            ->where('connectedAccounts.google.email', $expected[1])
            ->where('connectedAccounts.google.canLink', $expected[2])
            ->where('connectedAccounts.google.canUnlink', $expected[3])
            ->where('connectedAccounts.google.unlinkBlockedReason', $expected[4]));
})->with(['disconnected password', 'connected password', 'connected google-only', 'inconsistent passwordless']);

test('a legacy identity without provider email is reported as connected and unavailable', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    expect($user->authenticationIdentities()->sole()->provider_email)->toBeNull();

    $this->actingAs($user)->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('connectedAccounts.google.connected', true)
            ->where('connectedAccounts.google.email', null)
            ->where('connectedAccounts.google.canUnlink', true));
});

test('Security GET is read-only and exposes no identity subject epoch proof or token', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $identity = $user->authenticationIdentities()->sole();
    $version = $user->fresh()->auth_session_version;
    $remember = $user->remember_token;

    $this->actingAs($user)->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('auth.user.auth_session_version')
            ->missing('auth.user.authentication_identities')
            ->missing('connectedAccounts.google.provider_user_id')
            ->missing('connectedAccounts.google.subject')
            ->missing('connectedAccounts.google.auth_session_version')
            ->missing('google_account_link_pending'));

    expect($user->fresh()->auth_session_version)->toBe($version)
        ->and($user->fresh()->remember_token)->toBe($remember)
        ->and($identity->fresh()->provider_user_id)->toBe($identity->provider_user_id);
});

test('inactive and unverified users cannot reach the Connected Accounts props', function (string $state) {
    $user = $state === 'inactive'
        ? User::factory()->deactivatedAt()->create()
        : User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('security.edit'))
        ->assertRedirect($state === 'inactive' ? route('account.reactivate.show') : route('verification.notice'));
})->with(['inactive', 'unverified']);
