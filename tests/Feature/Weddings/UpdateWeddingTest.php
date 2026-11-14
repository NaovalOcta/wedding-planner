<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Carbon;

function weddingUpdatePayload(array $overrides = []): array
{
    return array_merge([
        'wedding_name' => 'Updated Wedding Name',
        'bride_name' => 'Updated Bride',
        'groom_name' => 'Updated Groom',
        'wedding_date' => '2027-08-15',
        'wedding_end_date' => '2027-08-16',
        'description' => 'Deskripsi pernikahan yang telah diperbarui.',
        'venue' => 'Grand Ballroom',
        'address' => 'Jl. Anggrek No. 10',
        'city' => 'Surabaya',
        'expected_cycle' => '1',
    ], $overrides);
}

test('allows owner to update wedding with the approved editable fields and immediate lifecycle status', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Original Name',
        'wedding_date' => '2026-09-10',
        'wedding_end_date' => '2026-09-12',
        'status' => 'Completed',
        'initial_guest_count' => 350,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);

    $response = $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_name' => $payload['wedding_name'],
        'bride_name' => $payload['bride_name'],
        'groom_name' => $payload['groom_name'],
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
        'description' => $payload['description'],
        'initial_guest_count' => 350,
        'venue' => $payload['venue'],
        'address' => $payload['address'],
        'city' => $payload['city'],
        'status' => 'Planning',
    ]);
});

test('allows update via PATCH method as well as PUT', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2027-01-10',
        'wedding_end_date' => '2027-01-10',
    ]);

    $response = $this->actingAs($owner)->patch(route('weddings.update', $wedding), $payload);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_name' => $payload['wedding_name'],
        'wedding_date' => '2027-01-10',
        'wedding_end_date' => '2027-01-10',
    ]);
});

test('validates single-day wedding date range where wedding_end_date equals wedding_date', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-10',
    ]);

    $this->actingAs($owner)
        ->put(route('weddings.update', $wedding), $payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-10',
    ]);
});

test('validates multi-day wedding date range where wedding_end_date is after wedding_date', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-12',
    ]);

    $this->actingAs($owner)
        ->put(route('weddings.update', $wedding), $payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-12',
    ]);
});

test('rejects invalid date range when wedding_end_date is before wedding_date without mutating data', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Original Untouched Wedding',
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-10',
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_name' => 'New Name Attempt',
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-09',
    ]);

    $this->actingAs($owner)
        ->from(route('weddings.show', $wedding))
        ->put(route('weddings.update', $wedding), $payload)
        ->assertRedirect(route('weddings.show', $wedding))
        ->assertSessionHasErrors(['wedding_end_date']);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_name' => 'Original Untouched Wedding',
        'wedding_date' => '2027-05-10',
        'wedding_end_date' => '2027-05-10',
        'status' => 'Planning',
    ]);
});

test('synchronizes status to Planning when updated date range is in the future', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'In Progress',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('Planning');
});

test('synchronizes status to In Progress when current date is within updated date range', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-09-20',
        'wedding_end_date' => '2026-09-24',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('In Progress');
});

test('synchronizes status to Completed when updated date range is in the past', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-09-10',
        'wedding_end_date' => '2026-09-20',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('Completed');
});

test('synchronizes status to In Progress on start date boundary', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-09-22',
        'wedding_end_date' => '2026-09-24',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('In Progress');
});

test('synchronizes status to In Progress on end date boundary', function () {
    Carbon::setTestNow('2026-09-24');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-09-22',
        'wedding_end_date' => '2026-09-24',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('In Progress');
});

test('evaluates single-day wedding boundaries during update', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-20',
    ]);

    Carbon::setTestNow('2026-12-19');
    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload);
    expect($wedding->fresh()->status)->toBe('Planning');

    Carbon::setTestNow('2026-12-20');
    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload);
    expect($wedding->fresh()->status)->toBe('In Progress');

    Carbon::setTestNow('2026-12-21');
    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload);
    expect($wedding->fresh()->status)->toBe('Completed');
});

test('ignores client attempts to directly override derived status', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'wedding_date' => '2026-12-20',
        'wedding_end_date' => '2026-12-22',
        'status' => 'Completed',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect($wedding->fresh()->status)->toBe('Planning');
});

test('protects system fields from client mutation during update', function () {
    Carbon::setTestNow('2026-09-22');

    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'rsvp_deadline_days_before' => 15,
        'onboarding_status' => 'completed',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload([
        'id' => 99999,
        'onboarding_status' => 'completed',
        'rsvp_deadline_days_before' => 30,
        'user_id' => $otherUser->id,
        'owner_id' => $otherUser->id,
        'deleted_at' => '2026-09-22 00:00:00',
    ]);

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    $fresh = $wedding->fresh();
    expect($fresh->id)->toBe($wedding->id);
    expect($fresh->onboarding_status)->toBe('completed');
    expect($fresh->rsvp_deadline_days_before)->toBe(15);
    expect($fresh->deleted_at)->toBeNull();
});

test('denies update to contextual member with 403 and prevents database mutation', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Protected Wedding Name',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $payload = weddingUpdatePayload(['wedding_name' => 'Hacked Wedding Name']);

    $this->actingAs($member)
        ->put(route('weddings.update', $wedding), $payload)
        ->assertForbidden();

    expect($wedding->fresh()->wedding_name)->toBe('Protected Wedding Name');
});

test('denies update to authenticated non-member with 403 and prevents database mutation', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Protected Wedding Name',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $payload = weddingUpdatePayload(['wedding_name' => 'Hacked Wedding Name']);

    $this->actingAs($outsider)
        ->put(route('weddings.update', $wedding), $payload)
        ->assertForbidden();

    expect($wedding->fresh()->wedding_name)->toBe('Protected Wedding Name');
});

test('redirects unauthenticated guest to login without modifying wedding', function () {
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Protected Wedding Name',
    ]);

    $payload = weddingUpdatePayload(['wedding_name' => 'Hacked Wedding Name']);

    $this->put(route('weddings.update', $wedding), $payload)
        ->assertRedirect(route('login.owner'));

    expect($wedding->fresh()->wedding_name)->toBe('Protected Wedding Name');
});

test('denies update to cancelled wedding even when requested by owner', function () {
    $owner = User::factory()->create();
    $cancelledWedding = Wedding::factory()->create([
        'wedding_name' => 'Cancelled Wedding',
        'status' => 'Cancelled',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($cancelledWedding)->create();

    $payload = weddingUpdatePayload(['wedding_name' => 'Attempted Update']);

    $this->actingAs($owner)
        ->put(route('weddings.update', $cancelledWedding), $payload)
        ->assertForbidden();

    $fresh = $cancelledWedding->fresh();
    expect($fresh->wedding_name)->toBe('Cancelled Wedding');
    expect($fresh->status)->toBe('Cancelled');
});

test('preserves owner and member memberships across wedding update', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $ownerMembership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $memberMembership = WeddingMember::factory()->for($member)->for($wedding)->create();

    $payload = weddingUpdatePayload();

    $this->actingAs($owner)->put(route('weddings.update', $wedding), $payload)->assertSessionHasNoErrors();

    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->count())->toBe(2);
    expect($ownerMembership->fresh()->role)->toBe('owner');
    expect($memberMembership->fresh()->role)->toBe('member');
});
