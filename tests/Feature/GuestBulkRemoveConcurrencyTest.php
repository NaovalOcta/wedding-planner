<?php

use App\Actions\Guests\BulkRemoveGuests;
use App\Actions\Guests\ManageGuestModeration;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/GuestRsvpWorker.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

test('bulk removal serializes with another committed moderation operation', function (string $scenario) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    $worker = null;

    try {
        [$owner, $wedding] = guestRsvpContext();
        $guest = Guest::factory()->verified('+6281234567890')->for($wedding)->create();
        $second = Guest::factory()->verified('+6281234567891')->for($wedding)->create();
        $foreign = Guest::factory()->for(Wedding::factory())->create();
        $rsvp = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
        $history = $rsvp->fresh()->getRawOriginal();
        $payload = [
            'guest_ids' => [(string) $guest->id, (string) $second->id],
            'moderation_versions' => [$guest->id => 0, $second->id => 0],
            'reason_code' => 'DUPLICATE_ENTRY',
            'expected_cycle' => '1',
        ];
        $bulk = app(BulkRemoveGuests::class);
        $moderate = app(ManageGuestModeration::class);
        if ($scenario === 'restore first') {
            $moderate->handle($owner, $wedding, $second, 'remove', 'DUPLICATE_ENTRY');
        }
        if ($scenario === 'capacity released first') {
            $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
            Rsvp::factory()->for($second)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
            $moderate->handle($owner, $wedding, $second, 'remove', 'DUPLICATE_ENTRY');
            $payload['guest_ids'] = [(string) $guest->id];
            $payload['moderation_versions'] = [$guest->id => 0];
        }

        DB::beginTransaction();
        User::query()->lockForUpdate()->findOrFail($owner->id);
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $restoreTarget = match ($scenario) {
            'bulk first' => $guest,
            'capacity released first' => $second,
            default => null,
        };
        $worker = $restoreTarget === null
            ? guestRsvpWorker('bulk-remove', $wedding, ['owner' => $owner->id, 'input' => $payload])
            : guestRsvpWorker('moderate', $wedding, ['owner' => $owner->id, 'guest' => $restoreTarget->id, 'moderation' => 'restore']);

        if ($scenario === 'restore first') {
            $moderate->handle($owner, $wedding, $second, 'restore');
        } else {
            $removed = $scenario === 'capacity released first' ? 1 : 2;
            expect($bulk->handle($owner, $wedding, $payload))->toBe(['removed' => $removed, 'already_removed' => 0]);
        }
        DB::commit();

        expect($worker->wait())->toBe(0);
        expect($worker->getOutput())->toContain(match ($scenario) {
            'duplicate' => 'RESULT:bulk:0:2',
            'restore first' => 'RESULT:validation:guest_ids',
            default => 'RESULT:success',
        });

        $guest->refresh();
        $second->refresh();
        expect($guest->removed_at !== null)->toBe(in_array($scenario, ['duplicate', 'capacity released first'], true))
            ->and($guest->moderation_version)->toBe(match ($scenario) {
                'restore first' => 0,
                'bulk first' => 2,
                default => 1,
            })
            ->and($second->removed_at !== null)->toBe(in_array($scenario, ['bulk first', 'duplicate'], true))
            ->and($second->moderation_version)->toBe(in_array($scenario, ['bulk first', 'duplicate'], true) ? 1 : 2);
        expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe($scenario === 'restore first' ? 0 : 1);
        expect(GuestMessageDelivery::query()->where('guest_id', $second->id)->count())->toBe(1);
        expect($rsvp->fresh()->getRawOriginal())->toBe($history);
        expect($foreign->fresh()->removed_at)->toBeNull()->and($foreign->fresh()->moderation_version)->toBe(0);
        if ($scenario === 'capacity released first') {
            expect($second->reconfirmation_reserved_pax)->toBe(2)->and($second->requires_reconfirmation)->toBeTrue();
        }
    } finally {
        $worker?->stop();
        IsolatedGuestVerification::close();
    }
})->with(['bulk first', 'restore first', 'duplicate', 'capacity released first']);
