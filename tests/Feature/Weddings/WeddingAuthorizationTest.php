<?php

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Gate;

test('unsupported membership roles cannot view a wedding', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);

    expect(Gate::forUser($user)->denies('view', $wedding))->toBeTrue();
    $this->actingAs($user)->get(route('weddings.show', $wedding))->assertForbidden();
})->with(['guest', 'Owner', '']);

test('owner entry and forged identifiers cannot replace contextual relationships', function (?string $entryState) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $member = Wedding::factory()->create();
    $other = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($member)->create();
    $this->actingAs($user);
    if ($entryState !== null) {
        $this->withSession(['authentication_entry.'.$entryState => ['entry' => 'owner', 'user_id' => $user->id]]);
    }

    foreach ([$owned, $member, $other] as $wedding) {
        $gate = Gate::forUser($user);
        expect($gate->allows('view', $wedding))->toBe($wedding->is($owned) || $wedding->is($member));
        foreach (['update', 'inviteMember', 'revokeInvitation', 'cancel'] as $ability) {
            expect($gate->allows($ability, $wedding))->toBe($wedding->is($owned));
        }
        expect($gate->allows('leave', $wedding))->toBe($wedding->is($member));
    }
    $this->get(route('weddings.show', $owned))->assertOk();
    $this->get(route('weddings.show', $member))->assertOk();
    $this->get(route('weddings.show', $other).'?wedding_id='.$owned->id.'&user_id='.$user->id.'&role=owner&entry=owner')->assertForbidden();
    foreach ([$member, $other] as $target) {
        $before = $target->fresh()->getAttributes();
        $this->put(route('weddings.update', $target), [
            'wedding_id' => $owned->id, 'user_id' => $user->id, 'role' => 'owner', 'wedding_name' => 'Forged',
        ])->assertForbidden();
        $this->post(route('weddings.onboarding.complete', $target), ['wedding_id' => $owned->id])->assertForbidden();
        $this->post(route('weddings.cancel', $target))->assertForbidden();
        $this->post(route('weddings.invitations.store', $target), ['email' => 'invitee@example.test', 'user_id' => $user->id, 'role' => 'owner'])->assertForbidden();
        expect($target->fresh()->getAttributes())->toBe($before);
    }
    expect($user->weddingMemberships()->count())->toBe(2);
})->with([null, 'pending', 'handoff']);

test('subsequent requests recheck removed and demoted relationships', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $member = Wedding::factory()->create();
    $ownership = WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($member)->create();
    $this->actingAs($user)->get(route('weddings.show', $member))->assertOk();
    $membership->delete();
    $this->get(route('weddings.show', $member))->assertForbidden();
    $ownership->update(['role' => 'member']);
    $this->put(route('weddings.update', $owned), ['role' => 'owner'])->assertForbidden();
    $this->post(route('weddings.invitations.store', $owned), ['email' => 'invitee@example.test', 'role' => 'owner'])->assertForbidden();
    $this->get(route('weddings.onboarding.edit', $owned))->assertForbidden();
    $this->get(route('weddings.show', $owned))->assertOk();
    $owned->delete();
    $this->get(route('weddings.show', $owned))->assertNotFound();
    $this->put(route('weddings.update', $owned), ['role' => 'owner'])->assertNotFound();
    $this->get(route('weddings.show', 999999))->assertNotFound();
    $this->put(route('weddings.update', 999999), ['role' => 'owner'])->assertNotFound();
});

test('account gates protect direct project and owner mutation requests', function (string $account) {
    $wedding = Wedding::factory()->create();
    if ($account === 'guest') {
        $destination = route('login');
    } else {
        $user = $account === 'unverified' ? User::factory()->unverified()->create() : User::factory()->deactivatedAt()->create();
        WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
        $this->actingAs($user);
        $destination = route($account === 'unverified' ? 'verification.notice' : 'account.reactivate.show');
    }
    $before = $wedding->fresh()->getAttributes();
    $this->get(route('weddings.show', $wedding))->assertRedirect($destination);
    $this->put(route('weddings.update', $wedding), ['wedding_name' => 'Forged'])->assertRedirect($destination);
    expect($wedding->fresh()->getAttributes())->toBe($before);
})->with(['guest', 'unverified', 'deactivated']);

test('resolves an owner and grants access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()
        ->for($user)
        ->for($wedding)
        ->owner()
        ->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership?->is($membership))->toBeTrue();
    expect($resolvedMembership?->role)->toBe('owner');
    expect(Gate::forUser($user)->allows('view', $wedding))->toBeTrue();
});

test('resolves a member and grants basic access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()
        ->for($user)
        ->for($wedding)
        ->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership?->is($membership))->toBeTrue();
    expect($resolvedMembership?->role)->toBe('member');
    expect(Gate::forUser($user)->allows('view', $wedding))->toBeTrue();
});

test('does not resolve a non-member and denies access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership)->toBeNull();
    expect(Gate::forUser($user)->denies('view', $wedding))->toBeTrue();
});

test('resolves each wedding role independently for the same user', function () {
    $user = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $memberWedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($ownedWedding)->owner()->create();
    WeddingMember::factory()->for($user)->for($memberWedding)->create();

    $resolver = app(ResolveWeddingMembership::class);

    expect($resolver->handle($user, $ownedWedding)?->role)->toBe('owner');
    expect($resolver->handle($user, $memberWedding)?->role)->toBe('member');
    expect(Gate::forUser($user)->allows('view', $ownedWedding))->toBeTrue();
    expect(Gate::forUser($user)->allows('view', $memberWedding))->toBeTrue();
});

test('grants invitation management only to the contextual owner', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('inviteMember', $wedding))->toBeTrue();
    expect(Gate::forUser($owner)->allows('revokeInvitation', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('inviteMember', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('revokeInvitation', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('inviteMember', $wedding))->toBeTrue();
});

test('grants update ability only to the contextual owner for an active wedding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('update', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('update', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('update', $wedding))->toBeTrue();
});

test('denies update ability to owner when the wedding is cancelled', function () {
    $owner = User::factory()->create();
    $cancelledWedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($cancelledWedding)->create();

    expect(Gate::forUser($owner)->denies('update', $cancelledWedding))->toBeTrue();
});

test('grants the leave ability only to the contextual member', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($member)->allows('leave', $wedding))->toBeTrue();
    expect(Gate::forUser($owner)->denies('leave', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('leave', $wedding))->toBeTrue();
});

test('grants view ability to owner for cancelled wedding but denies member and outsider', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('view', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('view', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('view', $wedding))->toBeTrue();
});

test('grants cancel ability only to owner when wedding is not cancelled', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('cancel', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('cancel', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('cancel', $wedding))->toBeTrue();
});

test('denies cancel ability to owner when wedding is already cancelled', function () {
    $owner = User::factory()->create();
    $cancelledWedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($cancelledWedding)->create();

    expect(Gate::forUser($owner)->denies('cancel', $cancelledWedding))->toBeTrue();
});

test('grants restore ability only to owner when wedding is cancelled', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('restore', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('restore', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('restore', $wedding))->toBeTrue();
});

test('denies restore ability to owner when wedding is not cancelled', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    expect(Gate::forUser($owner)->denies('restore', $wedding))->toBeTrue();
});

test('grants delete ability only to owner when wedding is cancelled', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    expect(Gate::forUser($owner)->allows('delete', $wedding))->toBeTrue();
    expect(Gate::forUser($member)->denies('delete', $wedding))->toBeTrue();
    expect(Gate::forUser($outsider)->denies('delete', $wedding))->toBeTrue();
});

test('denies delete ability to owner when wedding is not cancelled', function () {
    $planningOwner = User::factory()->create();
    $inProgressOwner = User::factory()->create();
    $completedOwner = User::factory()->create();
    $planningWedding = Wedding::factory()->create(['status' => 'Planning']);
    $inProgressWedding = Wedding::factory()->create(['status' => 'In Progress']);
    $completedWedding = Wedding::factory()->create(['status' => 'Completed']);

    WeddingMember::factory()->owner()->for($planningOwner)->for($planningWedding)->create();
    WeddingMember::factory()->owner()->for($inProgressOwner)->for($inProgressWedding)->create();
    WeddingMember::factory()->owner()->for($completedOwner)->for($completedWedding)->create();

    expect(Gate::forUser($planningOwner)->denies('delete', $planningWedding))->toBeTrue();
    expect(Gate::forUser($inProgressOwner)->denies('delete', $inProgressWedding))->toBeTrue();
    expect(Gate::forUser($completedOwner)->denies('delete', $completedWedding))->toBeTrue();
});
