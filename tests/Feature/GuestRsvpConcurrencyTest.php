<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Guests\ChangeGuestRsvp;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Actions\Guests\UpdateGuestRsvpSettings;
use App\Actions\Guests\VerifyGuestPhone;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

require_once __DIR__.'/../Fixtures/GuestRsvpWorker.php';

function cleanGuestRsvpContext(User $owner, Wedding $wedding): void
{
    $guestIds = Guest::query()->where('wedding_id', $wedding->id)->pluck('id');
    Rsvp::query()->whereIn('guest_id', $guestIds)->delete();
    Guest::query()->whereIn('id', $guestIds)->delete();
    PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->delete();
    WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
    Wedding::withTrashed()->whereKey($wedding->id)->forceDelete();
    User::query()->whereKey($owner->id)->delete();
}

test('X01 X02 X07 X08 independent processes use current locked state and exact domain outcomes', function (string $scenario) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    DB::rollBack();
    [$owner, $wedding, $token] = guestRsvpContext();
    $process = null;
    $response = null;
    $guest = null;
    if (in_array($scenario, ['change-change', 'initial-change'], true)) {
        $guest = Guest::factory()->verified()->for($wedding)->create();
        $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0, 'change_count' => 0]);
    }
    if (in_array($scenario, ['capacity', 'nested-capacity', 'initial-change'], true)) {
        $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
    }
    if ($scenario === 'cleanup-first') {
        $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->saveOrFail();
    }
    [$holderChallenge, $holderProof] = guestVerifiedProof($wedding, $scenario === 'change-change' ? 'change' : 'initial',
        $scenario === 'initial-change' ? '+6281234567891' : '+6281234567890', $scenario === 'change-change' ? 0 : null);
    [$workerChallenge, $workerProof] = guestVerifiedProof($wedding, in_array($scenario, ['change-change', 'initial-change'], true) ? 'change' : 'initial',
        in_array($scenario, ['capacity', 'nested-capacity'], true) ? '+6281234567891' : '+6281234567890', in_array($scenario, ['change-change', 'initial-change'], true) ? 0 : null);
    if (in_array($scenario, ['verify-verify', 'fifth-attempt'], true)) {
        $workerChallenge = guestPhoneChallenge($wedding);
        if ($scenario === 'fifth-attempt') {
            $workerChallenge->forceFill(['failed_attempts' => 4])->saveOrFail();
        }
    }
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 2];
    $workerInput = in_array($scenario, ['change-change', 'initial-change'], true) ? ['attendance_status' => 'hadir', 'pax_confirmed' => 2] : $input;
    $operation = match ($scenario) {
        'change-change', 'initial-change' => 'change', 'nested-capacity' => 'nested-submit',
        'submit-first-rotate', 'rotation-rotation' => 'rotate', 'submit-first-date' => 'date', 'submit-first-offset' => 'offset',
        'verify-verify', 'fifth-attempt' => 'verify', 'submit-first-cleanup' => 'cleanup', default => 'submit',
    };
    $expected = match ($scenario) {
        'same-phone', 'change-change' => 'validation:rsvp', 'capacity', 'nested-capacity', 'initial-change' => 'validation:pax_confirmed',
        'rotate-first' => 'validation:proof', 'date-first', 'offset-first' => 'validation:wedding',
        'verify-verify', 'fifth-attempt' => 'validation:code', 'rotation-rotation' => 'validation:invitation',
        'cleanup-first' => 'missing', default => 'success',
    };
    try {
        DB::beginTransaction();
        User::query()->lockForUpdate()->findOrFail($owner->id);
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = guestRsvpWorker($operation, $wedding, ['token' => $token, 'challenge' => $workerChallenge->id, 'proof' => $workerProof,
            'operation' => (string) Str::uuid(), 'input' => $workerInput, 'owner' => $owner->id, 'dates' => guestWeddingDates('2026-10-25', '2026-10-25')]);
        match ($scenario) {
            'rotate-first', 'rotation-rotation' => app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1),
            'date-first' => app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-10-25', '2026-10-25')),
            'offset-first' => app(UpdateGuestRsvpSettings::class)->handle($owner, $wedding, [
                'max_pax_per_rsvp' => $wedding->rsvp_max_pax,
                'capacity' => $wedding->rsvp_capacity_enabled ? (int) $wedding->rsvp_capacity : 0,
                'rsvp_deadline_days_before' => 365,
                'expected_cycle' => $wedding->planning_cycle_version,
            ]),
            'change-change' => app(ChangeGuestRsvp::class)->handle($wedding, $token, $holderChallenge->id, $holderProof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'),
            'verify-verify' => app(VerifyGuestPhone::class)->handle($wedding, $token, $workerChallenge->id, 'guest-session', 'initial', '012345', '1'),
            'fifth-attempt' => expect(fn () => app(VerifyGuestPhone::class)->handle($wedding, $token, $workerChallenge->id, 'guest-session', 'initial', '999999', '1'))->toThrow(ValidationException::class),
            'cleanup-first' => app(PermanentlyDeleteAccount::class)->handle($owner),
            default => app(SubmitGuestRsvp::class)->handle($wedding, $token, $holderChallenge->id, $holderProof, 'guest-session', (string) Str::uuid(), $input, '1'),
        };
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        preg_match('/RESULT:([^\r\n]+)/', $process->getOutput(), $matches);
        expect($matches[1] ?? null)->toBe($expected);
        if (in_array($scenario, ['same-phone', 'capacity', 'nested-capacity', 'submit-first-rotate', 'submit-first-date', 'submit-first-offset'], true)) {
            expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
            expect(Rsvp::query()->where('guest_id', Guest::query()->where('wedding_id', $wedding->id)->sole()->id)->sole()->pax_confirmed)->toBe(2);
        }
        if ($scenario === 'change-change') {
            expect($response->fresh()->pax_confirmed)->toBe(1);
            expect($response->fresh()->change_count)->toBe(1);
        }
        if ($scenario === 'initial-change') {
            expect($response->fresh()->pax_confirmed)->toBe(0);
            expect($response->fresh()->change_count)->toBe(0);
        }
        if ($scenario === 'fifth-attempt') {
            expect($workerChallenge->fresh()->failed_attempts)->toBe(5);
            expect($workerChallenge->fresh()->verified_at)->toBeNull();
        }
        if (in_array($scenario, ['cleanup-first', 'submit-first-cleanup'], true)) {
            $this->assertModelMissing($owner);
            $this->assertDatabaseMissing('weddings', ['id' => $wedding->id]);
            expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
            expect(PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        }
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        cleanGuestRsvpContext($owner, $wedding);
        DB::beginTransaction();
    }
})->with(['same-phone', 'capacity', 'nested-capacity', 'change-change', 'initial-change', 'rotate-first', 'submit-first-rotate', 'rotation-rotation', 'date-first', 'submit-first-date', 'offset-first', 'submit-first-offset', 'verify-verify', 'fifth-attempt', 'cleanup-first', 'submit-first-cleanup']);

test('X07 a different Wedding remains independently writable under an unrelated root lock', function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    DB::rollBack();
    [$owner, $wedding] = guestRsvpContext();
    [$other, $foreign, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($foreign);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = guestRsvpWorker('submit', $foreign, ['token' => $token, 'challenge' => $challenge->id, 'proof' => $proof, 'operation' => (string) Str::uuid(),
            'input' => ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1]], false);
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:success');
        DB::commit();
        $this->assertDatabaseHas('guests', ['wedding_id' => $foreign->id, 'phone_normalized' => '+6281234567890']);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        cleanGuestRsvpContext($owner, $wedding);
        cleanGuestRsvpContext($other, $foreign);
        DB::beginTransaction();
    }
});
