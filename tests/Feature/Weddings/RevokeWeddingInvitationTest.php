<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;

function revocableInvitation(): array
{
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $target = User::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $token = bin2hex(random_bytes(32));
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for($target, 'invitedUser')
        ->for($owner, 'invitedBy')
        ->create(['code_hash' => hash('sha256', $token)]);

    return [$owner, $wedding, $invitation, $token];
}

test('allows an owner to revoke a pending invitation', function () {
    [$owner, $wedding, $invitation] = revocableInvitation();

    $this->actingAs($owner)
        ->delete(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));

    expect($invitation->fresh()->revoked_at)->not->toBeNull();
    expect($invitation->fresh()->accepted_at)->toBeNull();
});

test('rejects redemption of a revoked invitation', function () {
    [$owner, $wedding, $invitation, $token] = revocableInvitation();

    $this->actingAs($owner)
        ->delete(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'));
    $this->actingAs($invitation->invitedUser)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $token, 'expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');
});

test('returns 403 when a member or non-member attempts to revoke an invitation', function () {
    [$owner, $wedding, $invitation] = revocableInvitation();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($member)
        ->delete(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertForbidden();
    $this->actingAs($outsider)
        ->delete(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertForbidden();

    expect($invitation->fresh()->revoked_at)->toBeNull();
});

test('returns 404 when an owner addresses an invitation through another Wedding', function () {
    [$owner, $wedding, $invitation] = revocableInvitation();
    $otherWedding = Wedding::factory()->create();
    WeddingMember::factory()->for($owner)->for($otherWedding)->create();

    $this->actingAs($owner)
        ->delete(route('weddings.invitations.destroy', [$otherWedding, $invitation]), ['expected_cycle' => '1'])
        ->assertNotFound();

    expect($invitation->fresh()->revoked_at)->toBeNull();
});

test('does not allow an accepted invitation to be revoked', function () {
    [$owner, $wedding, $invitation] = revocableInvitation();
    $invitation->update(['accepted_at' => now()]);

    $this->actingAs($owner)
        ->from(route('dashboard'))
        ->delete(route('weddings.invitations.destroy', [$wedding, $invitation]), ['expected_cycle' => '1'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('invitation');

    expect($invitation->fresh()->accepted_at)->not->toBeNull();
    expect($invitation->fresh()->revoked_at)->toBeNull();
});
