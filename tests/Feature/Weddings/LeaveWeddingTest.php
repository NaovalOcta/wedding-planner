<?php

use App\Actions\Weddings\ListAccessibleWeddings;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

function leavingMember(): array
{
    $member = User::factory()->create();
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $token = bin2hex(random_bytes(32));
    $invitation = WeddingInvitation::factory()
        ->for($wedding)
        ->for($member, 'invitedUser')
        ->for($owner, 'invitedBy')
        ->create([
            'code_hash' => hash('sha256', $token),
            'accepted_at' => now(),
        ]);

    return [$member, $owner, $wedding, $invitation, $token];
}

test('removes a member access immediately after leaving', function () {
    [$member, $owner, $wedding] = leavingMember();

    $this->actingAs($member)
        ->delete(route('weddings.membership.destroy', $wedding))
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseMissing('wedding_members', [
        'user_id' => $member->id,
        'wedding_id' => $wedding->id,
    ]);
    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertForbidden();
    $this->actingAs($member)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('navigationRecovery', true)->missing('accessibleWeddings'));
    expect(app(ListAccessibleWeddings::class)->handle($member))->toBe([]);
});

test('returns 403 when an owner or non-member attempts the member leave flow', function () {
    [$member, $owner, $wedding] = leavingMember();
    $outsider = User::factory()->create();

    $this->actingAs($owner)
        ->delete(route('weddings.membership.destroy', $wedding))
        ->assertForbidden();
    $this->actingAs($outsider)
        ->delete(route('weddings.membership.destroy', $wedding))
        ->assertForbidden();

    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $owner->id,
        'wedding_id' => $wedding->id,
        'role' => 'owner',
    ]);
});

test('requires a new invitation after a member leaves', function () {
    [$member, $owner, $wedding, $oldInvitation, $oldToken] = leavingMember();

    $this->actingAs($member)
        ->delete(route('weddings.membership.destroy', $wedding))
        ->assertRedirect(route('dashboard'));
    $this->actingAs($member)
        ->from(route('dashboard'))
        ->post(route('wedding-invitations.redeem'), ['code' => $oldToken])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('code');

    $newToken = bin2hex(random_bytes(32));
    WeddingInvitation::factory()
        ->for($wedding)
        ->for($member, 'invitedUser')
        ->for($owner, 'invitedBy')
        ->create(['code_hash' => hash('sha256', $newToken)]);

    $this->actingAs($member)
        ->post(route('wedding-invitations.redeem'), ['code' => $newToken])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $member->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);
    expect($oldInvitation->fresh()->accepted_at)->not->toBeNull();
});
