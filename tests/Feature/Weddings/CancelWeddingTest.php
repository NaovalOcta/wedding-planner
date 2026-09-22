<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

test('allows owner to cancel an active wedding and updates status to Cancelled', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->post(route('weddings.cancel', $wedding));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('preserves membership and child records when a wedding is cancelled', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'In Progress']);
    $ownerMembership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $memberMembership = WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.cancel', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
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

test('denies member from cancelling a wedding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $response = $this->actingAs($member)->post(route('weddings.cancel', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
    ]);
});

test('denies outsider from cancelling a wedding', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($outsider)->post(route('weddings.cancel', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
    ]);
});

test('redirects unauthenticated user trying to cancel a wedding to login', function () {
    $wedding = Wedding::factory()->create(['status' => 'Planning']);

    $response = $this->post(route('weddings.cancel', $wedding));

    $response->assertRedirect(route('login'));
});

test('denies owner from cancelling an already cancelled wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->post(route('weddings.cancel', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
    ]);
});

test('allows owner to access project page for cancelled wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->get(route('weddings.show', $wedding));

    $response->assertOk();
});

test('denies member from accessing project page for cancelled wedding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $response = $this->actingAs($member)->get(route('weddings.show', $wedding));

    $response->assertForbidden();
});
