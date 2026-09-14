<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

test('navigates wedding memberships through each model relationship', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()
        ->for($user)
        ->for($wedding)
        ->owner()
        ->create();

    expect($membership->user->is($user))->toBeTrue();
    expect($membership->wedding->is($wedding))->toBeTrue();
    expect($user->weddingMemberships)->toHaveCount(1);
    expect($user->weddingMemberships->first()->is($membership))->toBeTrue();
    expect($wedding->memberships)->toHaveCount(1);
    expect($wedding->memberships->first()->is($membership))->toBeTrue();
});

test('persists a wedding membership without timestamps', function () {
    $membership = WeddingMember::factory()->create();

    $this->assertModelExists($membership);
    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id,
        'user_id' => $membership->user_id,
        'wedding_id' => $membership->wedding_id,
        'role' => 'member',
    ]);

    expect($membership->usesTimestamps())->toBeFalse();
});
