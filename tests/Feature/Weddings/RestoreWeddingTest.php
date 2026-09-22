<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Carbon;

test('allows owner to restore cancelled wedding to Planning when current date is before wedding start date', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
        'deleted_at' => null,
    ]);
});

test('allows owner to restore cancelled wedding to In Progress on wedding start date boundary', function () {
    Carbon::setTestNow('2026-12-20');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
        'deleted_at' => null,
    ]);
});

test('allows owner to restore cancelled wedding to In Progress during wedding date range', function () {
    Carbon::setTestNow('2026-12-21');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
        'deleted_at' => null,
    ]);
});

test('allows owner to restore cancelled wedding to In Progress on wedding end date boundary', function () {
    Carbon::setTestNow('2026-12-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
        'deleted_at' => null,
    ]);
});

test('allows owner to restore cancelled wedding to Completed when current date is past wedding end date', function () {
    Carbon::setTestNow('2026-12-23');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.restore', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Completed',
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

    $response->assertRedirect(route('login'));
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

test('reactivates member project access after owner restores wedding without new membership', function () {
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

    // Member cannot view cancelled wedding
    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertForbidden();

    // Owner restores wedding
    $this->actingAs($owner)->post(route('weddings.restore', $wedding))->assertRedirect();

    // Member can now view restored wedding
    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertOk();

    // Existing membership remains the same
    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id,
        'user_id' => $member->id,
        'wedding_id' => $wedding->id,
        'role' => 'member',
    ]);
});
