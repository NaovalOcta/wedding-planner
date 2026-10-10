<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('deactivated accounts are redirected from normal access and can reactivate through the boundary', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(29))->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('account.reactivate.show'));
    $this->actingAs($user)->post(route('account.reactivate.store'))->assertRedirect(route('dashboard'));

    expect($user->fresh()->account_status->value)->toBe('active');
    expect($user->fresh()->deactivated_at)->toBeNull();
});

test('an account becomes eligible only strictly after the reactivation deadline', function () {
    $this->freezeTime();

    expect(User::factory()->deactivatedAt(now()->subDays(30)->addSecond())->create()->isEligibleForPermanentDeletion())->toBeFalse();
    expect(User::factory()->deactivatedAt(now()->subDays(30)->subSecond())->create()->isEligibleForPermanentDeletion())->toBeTrue();
});

test('reactivation screen resolves the actual local and Google account props', function (bool $google, bool $expired) {
    $user = ($google ? User::factory()->googleOnly() : User::factory())
        ->deactivatedAt($expired ? now()->subDays(31) : now()->subDay())->create();
    $this->actingAs($user)->get(route('account.reactivate.show'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/reactivate-account')->where('canReactivate', ! $expired)
        ->where('canPermanentlyDelete', $expired)->where('requiresGoogleReauthentication', $google)->where('status', null));
})->with(['local' => [false], 'Google-only' => [true]])->with(['within window' => [false], 'expired' => [true]]);

test('expired account reactivation returns the existing error without changing state', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $this->actingAs($user)->from(route('account.reactivate.show'))->followingRedirects()->post(route('account.reactivate.store'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/reactivate-account')
            ->where('errors.account', 'This account can no longer be reactivated.')->where('canReactivate', false));
    expect($user->fresh()->account_status->value)->toBe('deactivated');
});
