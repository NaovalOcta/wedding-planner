<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('returns every Wedding accessible through the authenticated user contextual memberships', function () {
    $user = User::factory()->create();
    $ownedWedding = Wedding::factory()->create(['wedding_name' => 'Owned Wedding']);
    $memberWedding = Wedding::factory()->create(['wedding_name' => 'Member Wedding']);
    $secondMemberWedding = Wedding::factory()->create(['wedding_name' => 'Second Member Wedding']);
    $unrelatedWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($ownedWedding)->create();
    WeddingMember::factory()->for($user)->for($memberWedding)->create();
    WeddingMember::factory()->for($user)->for($secondMemberWedding)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('accessibleWeddings', 3)
            ->where('accessibleWeddings.0.role', 'owner')
            ->where('accessibleWeddings.0.wedding.id', $ownedWedding->id)
            ->where('accessibleWeddings.0.wedding.weddingName', 'Owned Wedding')
            ->where('accessibleWeddings.1.role', 'member')
            ->where('accessibleWeddings.1.wedding.id', $memberWedding->id)
            ->where('accessibleWeddings.2.wedding.id', $secondMemberWedding->id)
            ->missing('accessibleWeddings.3')
        );

    expect($unrelatedWedding->id)->not->toBe($ownedWedding->id);
});

test('keeps direct Wedding access independently protected for a non-member', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($user)
        ->get(route('weddings.show', $wedding))
        ->assertForbidden();

});

test('includes status in accessible weddings payload including for cancelled weddings', function () {
    $user = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning']);
    $cancelledWedding = Wedding::factory()->create(['status' => 'Cancelled']);

    WeddingMember::factory()->owner()->for($user)->for($activeWedding)->create();
    WeddingMember::factory()->for($user)->for($cancelledWedding)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('accessibleWeddings', 2)
            ->where('accessibleWeddings.0.wedding.status', 'Planning')
            ->where('accessibleWeddings.1.wedding.status', 'Cancelled')
        );
});

test('excludes soft-deleted weddings from accessible weddings list', function () {
    $user = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning']);
    $softDeletedWedding = Wedding::factory()->create(['status' => 'Cancelled']);

    WeddingMember::factory()->owner()->for($user)->for($activeWedding)->create();
    $deletedMembership = WeddingMember::factory()->owner()->for($user)->for($softDeletedWedding)->create();

    $softDeletedWedding->delete();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('accessibleWeddings', 1)
            ->where('accessibleWeddings.0.wedding.id', $activeWedding->id)
        );

    $this->assertDatabaseHas('wedding_members', [
        'id' => $deletedMembership->id,
    ]);
});
