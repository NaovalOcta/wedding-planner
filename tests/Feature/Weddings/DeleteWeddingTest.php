<?php

use App\Actions\Weddings\ListAccessibleWeddings;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('blocks owner deletion of a cancelled wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->delete(route('weddings.destroy', $wedding));

    $response->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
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

test('blocked deletion preserves root and memberships', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    $ownerMembership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $memberMembership = WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->delete(route('weddings.destroy', $wedding))->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'deleted_at' => null,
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

    $wedding->delete();

    $this->actingAs($owner)
        ->get(route('weddings.show', $wedding))
        ->assertNotFound();
});

test('excludes historically soft deleted wedding from accessible weddings list', function () {
    $owner = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning', 'wedding_name' => 'Active Wedding']);
    $deletedWedding = Wedding::factory()->create(['status' => 'Cancelled', 'wedding_name' => 'Deleted Wedding']);

    WeddingMember::factory()->owner()->for($owner)->for($activeWedding)->create();
    WeddingMember::factory()->for($owner)->for($deletedWedding)->create();

    $deletedWedding->delete();

    $list = app(ListAccessibleWeddings::class)->handle($owner);
    expect($list)->toHaveCount(1);
    expect($list[0]['wedding']['id'])->toBe($activeWedding->id);
    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('navigationRecovery', true)->missing('accessibleWeddings'));
});
