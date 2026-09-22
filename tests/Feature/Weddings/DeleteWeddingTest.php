<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('allows owner to soft delete a cancelled wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertSoftDeleted('weddings', [
        'id' => $wedding->id,
    ]);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
    ]);
});

test('denies owner from deleting an active wedding with status Planning', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
    ]);
});

test('denies owner from deleting an active wedding with status In Progress', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'In Progress']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
    ]);
});

test('denies owner from deleting an active wedding with status Completed', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Completed']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
    ]);
});

test('denies member from deleting a cancelled wedding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $response = $this->actingAs($member)->delete(route('weddings.destroy', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
    ]);
});

test('denies outsider from deleting a cancelled wedding', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($outsider)->delete(route('weddings.destroy', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
    ]);
});

test('redirects unauthenticated user trying to delete a wedding to login', function () {
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);

    $response = $this->delete(route('weddings.destroy', $wedding));

    $response->assertRedirect(route('login'));
});

test('preserves child records when a wedding is soft deleted', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    $ownerMembership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $memberMembership = WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $this->assertSoftDeleted('weddings', [
        'id' => $wedding->id,
    ]);

    $this->assertDatabaseHas('wedding_members', [
        'id' => $ownerMembership->id,
        'user_id' => $owner->id,
        'wedding_id' => $wedding->id,
        'role' => 'owner',
    ]);

    $this->assertDatabaseHas('wedding_members', [
        'id' => $memberMembership->id,
        'user_id' => $member->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);
});

test('returns 404 on normal project route access for a soft deleted wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $this->actingAs($owner)
        ->get(route('weddings.show', $wedding))
        ->assertNotFound();
});

test('excludes soft deleted wedding from accessible weddings list', function () {
    $owner = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning', 'wedding_name' => 'Active Wedding']);
    $deletedWedding = Wedding::factory()->create(['status' => 'Cancelled', 'wedding_name' => 'Deleted Wedding']);

    WeddingMember::factory()->owner()->for($owner)->for($activeWedding)->create();
    WeddingMember::factory()->owner()->for($owner)->for($deletedWedding)->create();

    $this->actingAs($owner)->delete(route('weddings.destroy', $deletedWedding));

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('accessibleWeddings', 1)
            ->where('accessibleWeddings.0.wedding.id', $activeWedding->id)
        );
});
