<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\ReconfirmGuestRsvp;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/GuestRsvpWorker.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

test('management independent processes serialize on current root and preserve domain outcomes', function (string $scenario) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    $worker = null;
    try {
        expect(DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level)->toBe('REPEATABLE-READ');
        [$owner,$wedding,$token] = guestRsvpContext();
        $guest = Guest::factory()->verified()->for($wedding)->create();
        $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => in_array($scenario, ['settings-first-submit', 'override-first-submit'], true) ? 1 : 2, 'change_count' => 0]);
        $moderation = app(ManageGuestModeration::class);
        $pending = in_array($scenario, ['max-first-reconfirm', 'remove-first-reconfirm', 'reconfirm-first-remove', 'reissue-first-reconfirm', 'cleanup-first-reconfirm', 'reconfirm-first-cleanup', 'date-first-reconfirm', 'reconfirm-first-reconfirm', 'boundary-reconfirm'], true);
        if ($pending) {
            $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
            $moderation->handle($owner, $wedding, $guest, 'restore');
            $guest->refresh();
        }
        if (in_array($scenario, ['restore-first-submit', 'submit-first-restore'], true)) {
            $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
            $other = Guest::factory()->verified('+6281234567892')->for($wedding)->create();
            Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
            $response->forceFill(['pax_confirmed' => 3])->saveOrFail();
            $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
            $guest->refresh();
        }
        if (in_array($scenario, ['settings-first-reissue', 'reissue-first-settings'], true)) {
            $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 5])->saveOrFail();
            $other = Guest::factory()->verified('+6281234567892')->for($wedding)->create();
            Rsvp::factory()->for($other)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
            $response->forceFill(['pax_confirmed' => 3])->saveOrFail();
            $guest->forceFill(['requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
                'reconfirmation_issued_at' => now()->subDays(2), 'reconfirmation_expires_at' => now()->subDay(),
                'reconfirmation_reserved_pax' => 3])->saveOrFail();
        }
        if ($scenario === 'boundary-reconfirm') {
            $guest->forceFill(['reconfirmation_expires_at' => now('UTC')])->saveOrFail();
        }
        if (in_array($scenario, ['restore-first-delivery', 'cleanup-first-delivery'], true)) {
            $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
            $guest->refresh();
        }
        if ($scenario === 'override-first-submit') {
            $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 3])->saveOrFail();
        }
        [$challenge,$proof] = guestVerifiedProof($wedding, $pending ? 'reconfirm' : 'change', version: $guest->moderation_version);
        if ($pending) {
            $challenge->forceFill(['reconfirmation_guest_id' => $guest->id, 'reconfirmation_generation' => $guest->reconfirmation_generation])->saveOrFail();
        }
        $operation = $pending ? 'reconfirm' : 'change';
        $input = ['attendance_status' => 'hadir', 'pax_confirmed' => 2];
        $expected = match ($scenario) {
            'settings-first-submit','override-first-submit','max-first-reconfirm' => 'validation:pax_confirmed',
            'submit-first-settings' => 'success', // Lowering max_pax_per_rsvp never rejects grandfathered confirmed pax.
            'remove-first-change','remove-first-reconfirm','reissue-first-reconfirm' => 'validation:proof',
            'cleanup-first-reconfirm' => 'missing',
            'date-first-reconfirm' => 'validation:reconfirmation',
            'restore-first-submit','submit-first-restore','settings-first-reissue' => 'validation:pax_confirmed',
            'reissue-first-settings' => 'validation:capacity',
            'reconfirm-first-reconfirm' => 'validation:proof',
            'boundary-reconfirm' => 'validation:reconfirmation',
            default => 'success',
        };
        if (in_array($scenario, ['settings-first-submit', 'override-first-submit', 'restore-first-submit'], true)) {
            [$challenge,$proof] = guestVerifiedProof($wedding, phone: '+6281234567891');
            $operation = 'submit';
            $input = ['name' => 'Other Guest', ...$input];
        }
        if (in_array($scenario, ['submit-first-settings', 'reissue-first-settings'], true)) {
            $operation = 'settings';
        }
        if (in_array($scenario, ['reconfirm-first-remove', 'submit-first-restore', 'settings-first-reissue'], true)) {
            $operation = 'moderate';
        }
        if (in_array($scenario, ['restore-first-delivery', 'cleanup-first-delivery'], true)) {
            $operation = 'delivery';
        }
        if ($scenario === 'reconfirm-first-cleanup') {
            $operation = 'cleanup';
        }
        $data = ['owner' => $owner->id, 'guest' => $guest->id, 'token' => $token, 'challenge' => $challenge->id, 'proof' => $proof, 'operation' => (string) Str::uuid(), 'input' => $input,
            'settings' => in_array($scenario, ['settings-first-reissue', 'reissue-first-settings'], true)
                ? ['max_pax_per_rsvp' => 2, 'capacity' => 4, 'rsvp_deadline_days_before' => 15, 'expected_cycle' => '1']
                : ['max_pax_per_rsvp' => 1, 'capacity' => 0, 'rsvp_deadline_days_before' => 15, 'expected_cycle' => '1'],
            'moderation' => match ($scenario) {
                'submit-first-restore' => 'restore',
                'settings-first-reissue' => 'reissue',
                default => 'remove',
            },
            'reason' => match ($scenario) {
                'submit-first-restore', 'settings-first-reissue' => null,
                default => 'ADMIN_CORRECTION',
            },
            'intent' => GuestMessageDelivery::query()->where('guest_id', $guest->id)->orderByDesc('id')->value('id')];
        DB::beginTransaction();
        User::query()->lockForUpdate()->findOrFail($owner->id);
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $worker = guestRsvpWorker($operation, $wedding, $data);
        match ($scenario) {
            'settings-first-submit','max-first-reconfirm' => app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding, $data['settings']),
            'submit-first-settings' => app(SubmitGuestRsvp::class)->handle($wedding, $token, ...(function () use ($wedding) {
                [$c,$p] = guestVerifiedProof($wedding, phone: '+6281234567891');

                return [$c->id, $p, 'guest-session', (string) Str::uuid(), ['name' => 'New', 'attendance_status' => 'hadir', 'pax_confirmed' => 2], '1'];
            })()),
            'override-first-submit' => app(OverrideGuestRsvp::class)->handle($owner, $wedding, $guest, ['attendance_status' => 'hadir', 'pax_confirmed' => 2]),
            'remove-first-change','remove-first-reconfirm' => $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION'),
            'restore-first-delivery' => $moderation->handle($owner, $wedding, $guest, 'restore'),
            'restore-first-submit' => $moderation->handle($owner, $wedding, $guest, 'restore'),
            'submit-first-restore' => (function () use ($wedding, $token) {
                [$c,$p] = guestVerifiedProof($wedding, phone: '+6281234567893');

                app(SubmitGuestRsvp::class)->handle($wedding, $token, $c->id, $p, 'guest-session', (string) Str::uuid(), ['name' => 'Submit Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 2], '1');
            })(),
            'reconfirm-first-reconfirm' => app(ReconfirmGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1'),
            'settings-first-reissue' => app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding, $data['settings']),
            'reissue-first-settings' => $moderation->handle($owner, $wedding, $guest, 'reissue'),
            'boundary-reconfirm' => null,
            'reissue-first-reconfirm' => (function () use ($guest, $owner, $wedding, $moderation) {
                $guest->forceFill(['reconfirmation_expires_at' => now()])->saveOrFail();
                $moderation->handle($owner, $wedding, $guest, 'reissue');
            })(),
            'cleanup-first-reconfirm','cleanup-first-delivery' => (function () use ($owner) {
                $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()->subDays(31)])->saveOrFail();
                app(PermanentlyDeleteAccount::class)->handle($owner);
            })(),
            'reconfirm-first-remove','reconfirm-first-cleanup' => app(ReconfirmGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1'),
            'date-first-reconfirm' => app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-10-23', '2026-11-30')),
        };
        DB::commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getErrorOutput())->toBe('')->and($worker->getOutput())->toContain('ATTEMPT')->toContain('RESULT:'.$expected)->not->toContain('database-error')->not->toContain('RESULT:error');
        if (in_array($scenario, ['remove-first-change', 'remove-first-reconfirm', 'reconfirm-first-remove'], true)) {
            expect($guest->fresh()->removed_at)->not->toBeNull();
        }
        if ($scenario === 'restore-first-delivery') {
            expect(GuestMessageDelivery::findOrFail($data['intent'])->state)->toBe('suppressed');
        }
        if (in_array($scenario, ['cleanup-first-reconfirm', 'reconfirm-first-cleanup', 'cleanup-first-delivery'], true)) {
            $this->assertModelMissing($guest);
        }
        if ($scenario === 'restore-first-submit') {
            expect($guest->fresh()->reconfirmation_reserved_pax)->toBe(3);
            expect(Guest::query()->where('wedding_id', $wedding->id)->where('phone_normalized', '+6281234567891')->exists())->toBeFalse();
        }
        if ($scenario === 'submit-first-restore') {
            expect($guest->fresh()->removed_at)->not->toBeNull();
            $created = Guest::query()->where('wedding_id', $wedding->id)->where('phone_normalized', '+6281234567893')->sole();
            expect(Rsvp::query()->where('guest_id', $created->id)->sole()->pax_confirmed)->toBe(2);
        }
        if ($scenario === 'reissue-first-settings') {
            expect($wedding->fresh()->rsvp_capacity)->toBe(5)->and($guest->fresh()->reconfirmation_reserved_pax)->toBe(3);
        }
        if ($scenario === 'settings-first-reissue') {
            expect($wedding->fresh()->rsvp_capacity)->toBe(4);
            expect($guest->fresh()->reconfirmation_expires_at->toDateTimeString())->toBe(now()->subDay()->toDateTimeString());
        }
        if ($scenario === 'reconfirm-first-reconfirm') {
            expect($guest->fresh()->requires_reconfirmation)->toBeFalse()->and($guest->fresh()->reconfirmation_reserved_pax)->toBeNull();
        }
        if ($scenario === 'boundary-reconfirm') {
            expect($guest->fresh()->requires_reconfirmation)->toBeTrue()
                ->and($guest->fresh()->reconfirmation_consumed_at)->toBeNull()
                ->and($guest->fresh()->reconfirmation_reserved_pax)->toBe(2);
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        } if ($worker?->isRunning()) {
            $worker->stop();
        } IsolatedGuestVerification::close();
    }
})->with(['settings-first-submit', 'submit-first-settings', 'override-first-submit', 'remove-first-change', 'max-first-reconfirm', 'remove-first-reconfirm', 'reconfirm-first-remove', 'restore-first-delivery', 'reissue-first-reconfirm', 'cleanup-first-reconfirm', 'reconfirm-first-cleanup', 'cleanup-first-delivery', 'date-first-reconfirm', 'restore-first-submit', 'submit-first-restore', 'reconfirm-first-reconfirm', 'settings-first-reissue', 'reissue-first-settings', 'boundary-reconfirm']);
