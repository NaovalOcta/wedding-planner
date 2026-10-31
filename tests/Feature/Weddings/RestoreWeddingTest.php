<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Carbon;

test('blocks restore before wedding start date without changing cancelled root', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $response->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('blocks restore on wedding start date boundary', function () {
    Carbon::setTestNow('2026-12-20');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('blocks restore during wedding date range', function () {
    Carbon::setTestNow('2026-12-21');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('blocks restore on wedding end date boundary', function () {
    Carbon::setTestNow('2026-12-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('blocks restore after wedding end date', function () {
    Carbon::setTestNow('2026-12-23');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertStatus(410);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
        'deleted_at' => null,
    ]);
});

test('denies member from restoring a cancelled wedding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $response = $this->actingAs($member)->post(route('weddings.restore', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
    ]);
});

test('denies outsider from restoring a cancelled wedding', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($outsider)->post(route('weddings.restore', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Cancelled',
    ]);
});

test('redirects unauthenticated user trying to restore a wedding to login', function () {
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);

    $response = $this->post(route('weddings.restore', $wedding));

    $response->assertRedirect(route('login.owner'));
});

test('denies owner from restoring a non-cancelled wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $response->assertForbidden();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
    ]);
});

test('blocked restore leaves member project access denied and membership intact', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $membership = WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertForbidden();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertStatus(410);

    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertForbidden();

    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id,
        'user_id' => $member->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);
});
