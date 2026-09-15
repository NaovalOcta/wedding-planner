<?php

use App\Models\User;

test('deactivated accounts are redirected from normal access and can reactivate through the boundary', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(29))->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('account.reactivate.show'));
    $this->actingAs($user)->post(route('account.reactivate.store'))->assertRedirect(route('dashboard'));

    expect($user->fresh()->account_status->value)->toBe('active');
    expect($user->fresh()->deactivated_at)->toBeNull();
});

test('an account becomes eligible only strictly after the reactivation deadline', function () {
    expect(User::factory()->deactivatedAt(now()->subDays(30)->addSecond())->create()->isEligibleForPermanentDeletion())->toBeFalse();
    expect(User::factory()->deactivatedAt(now()->subDays(30)->subSecond())->create()->isEligibleForPermanentDeletion())->toBeTrue();
});
