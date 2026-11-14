<?php

use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

/** @return array{guest_ids: list<string>, moderation_versions: array<string,int>, reason_code: string, expected_cycle: string} */
function bulkRemovePayload(array $guests, int $cycle = 1): array
{
    $ids = [];
    $versions = [];
    foreach ($guests as $guest) {
        $ids[] = (string) $guest->id;
        $versions[(string) $guest->id] = (int) $guest->moderation_version;
    }

    return ['guest_ids' => $ids, 'moderation_versions' => $versions, 'reason_code' => 'DUPLICATE_ENTRY', 'expected_cycle' => (string) $cycle];
}

test('bulk remove of one guest removes it and records exactly one individual intent', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$guest]))
        ->assertOk()->assertJsonPath('state', 'saved')->assertJsonPath('removed', 1)->assertJsonPath('already_removed', 0);
    expect($guest->fresh()->removed_at)->not->toBeNull()->and($guest->fresh()->moderation_version)->toBe(1)
        ->and($guest->fresh()->removal_reason_code)->toBe('DUPLICATE_ENTRY');
    expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe(1);
});

test('bulk remove of exactly fifty guests succeeds and records fifty intents', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guests = [];
    foreach (range(1, 50) as $i) {
        $guests[] = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6285555'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'phone_number' => '+6285555'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
    }
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload($guests))
        ->assertOk()->assertJsonPath('removed', 50);
    expect(Guest::query()->where('wedding_id', $wedding->id)->whereNotNull('removed_at')->count())->toBe(50);
    expect(GuestMessageDelivery::query()->count())->toBe(50);
});

test('bulk remove rejects fifty one ids duplicates and malformed identifiers', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $ids = [];
    $versions = [];
    foreach (range(1, 51) as $i) {
        $ids[] = (string) (9000000 + $i);
        $versions[(string) (9000000 + $i)] = 0;
    }
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), ['guest_ids' => $ids, 'moderation_versions' => $versions, 'reason_code' => 'ADMIN_CORRECTION', 'expected_cycle' => '1'])->assertUnprocessable();
    $this->postJson(route('weddings.guests.bulk-remove', $wedding), ['guest_ids' => [(string) $guest->id, (string) $guest->id], 'moderation_versions' => [(string) $guest->id => 0], 'reason_code' => 'ADMIN_CORRECTION', 'expected_cycle' => '1'])->assertUnprocessable();
    $this->postJson(route('weddings.guests.bulk-remove', $wedding), ['guest_ids' => ['01'], 'moderation_versions' => ['01' => 0], 'reason_code' => 'ADMIN_CORRECTION', 'expected_cycle' => '1'])->assertUnprocessable();
    $this->postJson(route('weddings.guests.bulk-remove', $wedding), ['guest_ids' => ['0'], 'moderation_versions' => ['0' => 0], 'reason_code' => 'ADMIN_CORRECTION', 'expected_cycle' => '1'])->assertUnprocessable();
    expect($guest->fresh()->removed_at)->toBeNull();
});

test('bulk remove rejects foreign wedding guests as a whole batch', function () {
    [$owner, $wedding] = guestRsvpContext();
    $mine = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6286666000001']);
    $foreign = Guest::factory()->verified()->for(Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']))->create(['phone_normalized' => '+6286666000002']);
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$mine, $foreign]))->assertUnprocessable();
    expect($mine->fresh()->removed_at)->toBeNull()->and($foreign->fresh()->removed_at)->toBeNull();
    expect(GuestMessageDelivery::query()->count())->toBe(0);
});

test('bulk remove is owner-only and denies members and outsiders', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    $this->actingAs($member)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$guest]))->assertForbidden();
    $this->actingAs(User::factory()->create())->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$guest]))->assertForbidden();
    expect($guest->fresh()->removed_at)->toBeNull();
});

test('bulk remove refuses stale cycles', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$guest]))->assertStatus(409);
    expect($guest->fresh()->removed_at)->toBeNull();
});

test('a version conflict anywhere rolls the whole batch back', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guests = [];
    foreach (range(1, 10) as $i) {
        $guests[] = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6287777000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
    }
    $payload = bulkRemovePayload($guests);
    $guests[3]->forceFill(['moderation_version' => 5])->saveOrFail();
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertUnprocessable();
    foreach ($guests as $guest) {
        expect($guest->fresh()->removed_at)->toBeNull();
    }
    expect(GuestMessageDelivery::query()->count())->toBe(0);
});

test('an exact retry is a silent no-op and creates no second intent', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guests = [];
    foreach (range(1, 3) as $i) {
        $guests[] = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6288888000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
    }
    $payload = bulkRemovePayload($guests);
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertOk()->assertJsonPath('removed', 3);
    $this->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)
        ->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('already_removed', 3);
    expect(GuestMessageDelivery::query()->count())->toBe(3);
    expect(Guest::query()->whereIn('id', array_column($guests, 'id'))->orderBy('id')->pluck('moderation_version')->all())->toBe([1, 1, 1]);
});

test('a stale retry after a restore conflicts instead of removing the guest again', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $payload = bulkRemovePayload([$guest]);
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertOk();
    $this->postJson(route('weddings.guests.restore', [$wedding, $guest]), ['expected_cycle' => '1'])->assertOk();

    $this->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertUnprocessable();
    expect($guest->fresh()->removed_at)->toBeNull()->and($guest->fresh()->moderation_version)->toBe(2);
});

test('a stale retry with a different reason conflicts even when the guest stays removed', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $payload = bulkRemovePayload([$guest]);
    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertOk();
    $payload['reason_code'] = 'UNCLEAR_IDENTITY';

    $this->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertUnprocessable();
    expect($guest->fresh()->removal_reason_code)->toBe('DUPLICATE_ENTRY');
});

test('bulk remove requires rendered moderation versions for every selected id', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guests = [];
    foreach (range(1, 2) as $i) {
        $guests[] = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6289999000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
    }
    $payload = bulkRemovePayload($guests);
    unset($payload['moderation_versions'][(string) $guests[1]->id]);

    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), $payload)->assertUnprocessable();
    expect($guests[0]->fresh()->removed_at)->toBeNull()->and($guests[1]->fresh()->removed_at)->toBeNull();
});

test('bulk remove does not touch guests that are not selected or their attendance data', function () {
    [$owner, $wedding] = guestRsvpContext();
    $selected = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6280000000001']);
    $untouched = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6280000000002']);
    Rsvp::factory()->for($untouched)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    $before = $untouched->rsvp->fresh()->getAttributes();

    $this->actingAs($owner)->postJson(route('weddings.guests.bulk-remove', $wedding), bulkRemovePayload([$selected]))->assertOk()->assertJsonPath('removed', 1);

    expect($untouched->fresh()->removed_at)->toBeNull()->and($untouched->rsvp->fresh()->getAttributes())->toBe($before);
});

test('bulk remove through the inertia form flow commits and redirects without a false failure', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $this->actingAs($owner)->withHeaders(['X-Inertia' => 'true'])
        ->post(route('weddings.guests.bulk-remove', $wedding), [
            'guest_ids' => [(string) $guest->id],
            'moderation_versions' => [(string) $guest->id => 0],
            'reason_code' => 'DUPLICATE_ENTRY',
            'expected_cycle' => '1',
        ])->assertRedirect(route('weddings.guests.index', $wedding));
    expect($guest->fresh()->removed_at)->not->toBeNull();
});
