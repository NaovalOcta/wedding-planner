<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\OverrideGuestRsvp;
use App\Actions\Guests\ReconfirmGuestRsvp;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Actions\Guests\UpdateGuestCapacity;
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
        $pending = in_array($scenario, ['max-first-reconfirm', 'remove-first-reconfirm', 'reconfirm-first-remove', 'reissue-first-reconfirm', 'cleanup-first-reconfirm', 'reconfirm-first-cleanup', 'date-first-reconfirm'], true);
        if ($pending) {
            $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
            $moderation->handle($owner, $wedding, $guest, 'restore');
            $guest->refresh();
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
            'submit-first-settings' => 'validation:max_pax_per_rsvp',
            'remove-first-change','remove-first-reconfirm','reissue-first-reconfirm' => 'validation:proof',
            'cleanup-first-reconfirm' => 'missing',
            'date-first-reconfirm' => 'validation:reconfirmation',
            default => 'success',
        };
        if (in_array($scenario, ['settings-first-submit', 'override-first-submit'], true)) {
            [$challenge,$proof] = guestVerifiedProof($wedding, phone: '+6281234567891');
            $operation = 'submit';
            $input = ['name' => 'Other Guest', ...$input];
        }
        if ($scenario === 'submit-first-settings') {
            $operation = 'settings';
        }
        if ($scenario === 'reconfirm-first-remove') {
            $operation = 'moderate';
        }
        if (in_array($scenario, ['restore-first-delivery', 'cleanup-first-delivery'], true)) {
            $operation = 'delivery';
        }
        if ($scenario === 'reconfirm-first-cleanup') {
            $operation = 'cleanup';
        }
        $data = ['owner' => $owner->id, 'guest' => $guest->id, 'token' => $token, 'challenge' => $challenge->id, 'proof' => $proof, 'operation' => (string) Str::uuid(), 'input' => $input,
            'settings' => ['max_pax_per_rsvp' => 1, 'capacity_enabled' => false, 'capacity' => null], 'moderation' => 'remove', 'reason' => 'ADMIN_CORRECTION',
            'intent' => GuestMessageDelivery::query()->where('guest_id', $guest->id)->orderByDesc('id')->value('id')];
        DB::beginTransaction();
        User::query()->lockForUpdate()->findOrFail($owner->id);
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $worker = guestRsvpWorker($operation, $wedding, $data);
        match ($scenario) {
            'settings-first-submit','max-first-reconfirm' => app(UpdateGuestCapacity::class)->handle($owner, $wedding, $data['settings']),
            'submit-first-settings' => app(SubmitGuestRsvp::class)->handle($wedding, $token, ...(function () use ($wedding) {
                [$c,$p] = guestVerifiedProof($wedding, phone: '+6281234567891');

                return [$c->id, $p, 'guest-session', (string) Str::uuid(), ['name' => 'New', 'attendance_status' => 'hadir', 'pax_confirmed' => 2]];
            })()),
            'override-first-submit' => app(OverrideGuestRsvp::class)->handle($owner, $wedding, $guest, ['attendance_status' => 'hadir', 'pax_confirmed' => 2]),
            'remove-first-change','remove-first-reconfirm' => $moderation->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION'),
            'restore-first-delivery' => $moderation->handle($owner, $wedding, $guest, 'restore'),
            'reissue-first-reconfirm' => (function () use ($guest, $owner, $wedding, $moderation) {
                $guest->forceFill(['reconfirmation_expires_at' => now()])->saveOrFail();
                $moderation->handle($owner, $wedding, $guest, 'reissue');
            })(),
            'cleanup-first-reconfirm','cleanup-first-delivery' => (function () use ($owner) {
                $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()->subDays(31)])->saveOrFail();
                app(PermanentlyDeleteAccount::class)->handle($owner);
            })(),
            'reconfirm-first-remove','reconfirm-first-cleanup' => app(ReconfirmGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input),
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
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        } if ($worker?->isRunning()) {
            $worker->stop();
        } IsolatedGuestVerification::close();
    }
})->with(['settings-first-submit', 'submit-first-settings', 'override-first-submit', 'remove-first-change', 'max-first-reconfirm', 'remove-first-reconfirm', 'reconfirm-first-remove', 'restore-first-delivery', 'reissue-first-reconfirm', 'cleanup-first-reconfirm', 'reconfirm-first-cleanup', 'cleanup-first-delivery', 'date-first-reconfirm']);
