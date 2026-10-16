<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use Carbon\CarbonInterface;

test('persists an invitation with its contextual relationships and datetime lifecycle fields', function () {
    $wedding = Wedding::factory()->create();
    $invitedUser = User::factory()->create();
    $invitedBy = User::factory()->create();
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for($invitedUser, 'invitedUser')
        ->for($invitedBy, 'invitedBy')
        ->create();

    $this->assertModelExists($invitation);
    expect($invitation->wedding->is($wedding))->toBeTrue();
    expect($invitation->invitedUser->is($invitedUser))->toBeTrue();
    expect($invitation->invitedBy->is($invitedBy))->toBeTrue();
    expect($invitation->expires_at)->toBeInstanceOf(CarbonInterface::class);
    expect($invitation->accepted_at)->toBeNull();
    expect($invitation->revoked_at)->toBeNull();
});

test('hides its verifier from serialized model data', function () {
    $invitation = WeddingInvitation::factory()->create();

    expect($invitation->toArray())->not->toHaveKey('code_hash');
});

test('derives usable lifecycle state from the lifecycle timestamps', function () {
    expect(WeddingInvitation::factory()->make()->isUsable())->toBeTrue();
    expect(WeddingInvitation::factory()->expired()->make()->isUsable())->toBeFalse();
    expect(WeddingInvitation::factory()->accepted()->make()->isUsable())->toBeFalse();
    expect(WeddingInvitation::factory()->revoked()->make()->isUsable())->toBeFalse();
});
