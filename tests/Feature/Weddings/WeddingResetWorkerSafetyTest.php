<?php

use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestRemovalTransport;
use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\ProcessGuestRemovalDelivery;
use App\Actions\Guests\PurgeGuestVerification;
use App\Actions\Guests\VerifyGuestPhone;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../../Fixtures/GuestRsvpWorker.php';
require_once __DIR__.'/../../Fixtures/IsolatedGuestVerification.php';

class RecordingRemovalTransport extends GuestRemovalTransport
{
    public int $sent = 0;

    public ?Closure $duringSend = null;

    public bool $throwUnknown = false;

    public function available(): bool
    {
        return true;
    }

    public function isSimulation(): bool
    {
        return true;
    }

    public function send(string $key, string $phone, string $message): string
    {
        $this->sent++;
        if ($this->duringSend) {
            ($this->duringSend)();
        }
        if ($this->throwUnknown) {
            throw new RuntimeException('Provider outcome could not be determined.');
        }

        return 'fake-ack';
    }
}

class HookedGuestOtpTransport implements GuestOtpTransport
{
    /** @var array<string, array{phone: string, code: string}> */
    public array $sent = [];

    public ?Closure $duringSend = null;

    public function assertAvailable(): void
    {
        if (! app()->environment('local', 'testing') || config('guest-rsvp.transport') !== 'fake') {
            throw new HttpException(503, 'Phone verification is unavailable.');
        }
    }

    public function send(string $challengeId, #[SensitiveParameter] string $phone, #[SensitiveParameter] string $code): string
    {
        $this->assertAvailable();
        $this->sent[$challengeId] = ['phone' => $phone, 'code' => $code];
        if ($this->duringSend) {
            ($this->duringSend)();
        }

        return 'fake_accepted';
    }
}

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

function workerSafetyContext(string $key): array
{
    $owner = User::factory()->create(['name' => "Worker Owner {$key}"]);
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => "Worker Wedding {$key}",
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
        'rsvp_capacity_enabled' => true,
        'rsvp_capacity' => 2,
        'rsvp_max_pax' => 2,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $guest = Guest::factory()->verified('+62813000000')->for($wedding)->create(['name' => "Worker Guest {$key}"]);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'remove', 'NOT_RECOGNIZED');
    $intent = GuestMessageDelivery::query()->where('guest_id', $guest->id)->firstOrFail();

    return [$owner, $wedding, $guest, $intent];
}

test('Timeline A sequence: reset committed before the worker claims suppresses all delivery', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('a-seq');
    $transport = new RecordingRemovalTransport;
    app()->instance(GuestRemovalTransport::class, $transport);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    expect($transport->sent)->toBe(0);
    expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe(0);
});

test('Timeline A barrier: a reset committed while the worker waits on the root leaves nothing for the worker', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('a-barrier');

    DB::beginTransaction();
    $worker = null;
    try {
        $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
        $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

        $worker = guestRsvpWorker('delivery', $wedding, ['intent' => $intent->id]);

        app(ResetWedding::class)->handle($lockedOwner, $lockedWedding, '1');
        DB::commit();
    } catch (Throwable $exception) {
        DB::rollBack();
        $worker?->stop();

        throw $exception;
    }

    $worker->wait();
    expect($worker->getExitCode())->toBe(0, $worker->getOutput().$worker->getErrorOutput());
    expect(GuestMessageDelivery::query()->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('Timeline B sequence: a claimed intent whose cycle moves before the recheck is suppressed, never sent', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('b-suppress');
    $transport = new RecordingRemovalTransport;
    app()->instance(GuestRemovalTransport::class, $transport);

    // Occurrence 1 = claim (captures epoch), occurrence 2 = pre-send recheck.
    // Flip the cycle after the claim commits but before the recheck executes.
    $weddingsLocks = 0;
    DB::connection()->beforeExecuting(function (string $sql) use (&$weddingsLocks, $wedding): void {
        $lower = strtolower($sql);
        if (str_contains($sql, '`weddings`') && str_contains($lower, 'for update')) {
            $weddingsLocks++;
            if ($weddingsLocks === 2) {
                DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
            }
        }
    });

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    $intent->refresh();
    expect($transport->sent)->toBe(0)
        ->and($intent->state)->toBe('suppressed')
        ->and($intent->suppressed_at)->not->toBeNull()
        ->and($intent->claimed_until)->toBeNull();
});

test('Timeline B claim committed then the row disappears before the recheck means silence, not a send', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('b-claimed');
    $transport = new RecordingRemovalTransport;
    app()->instance(GuestRemovalTransport::class, $transport);
    // Claim committed seconds ago (as a worker that just won the claim would have it).
    $intent->forceFill(['state' => 'processing', 'attempts' => 1, 'claimed_until' => now('UTC')->addSeconds(60)])->saveOrFail();

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    expect($transport->sent)->toBe(0);
    expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('Timeline C: provider acceptance after the last enforceable check cannot finalize into the next cycle', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('c-accept');
    $transport = new RecordingRemovalTransport;
    // The provider answers (accepted) and the reset happens before finalize.
    $transport->duringSend = fn () => app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');
    app()->instance(GuestRemovalTransport::class, $transport);

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    // The message may have gone out; the ledger row is gone and is never recreated.
    expect($transport->sent)->toBe(1);
    expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect(DB::table('weddings')->where('id', $wedding->id)->value('onboarding_status'))->toBe('incomplete');
});

test('Timeline C2: an unknown provider outcome after the reset boundary is not retried or resurrected', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('c-unknown');
    $transport = new RecordingRemovalTransport;
    $transport->throwUnknown = true;
    $transport->duringSend = fn () => app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');
    app()->instance(GuestRemovalTransport::class, $transport);

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    $path = $transport->sent;
    expect($path)->toBe(1);
    expect(GuestMessageDelivery::query()->where('guest_id', $guest->id)->count())->toBe(0);

    // A retry after Reset must not resend the uncertain message.
    $this->artisan('guests:dispatch-removals')->assertSuccessful();
    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
    expect($transport->sent)->toBe(1);
    expect(GuestMessageDelivery::query()->count())->toBe(0);
});

test('Timeline C3: a stale attempt whose cycle moved before finalize writes nothing', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('c-finalize');
    $transport = new RecordingRemovalTransport;
    // Claim commits (cycle 1), provider accepts; the cycle moves before finalize without resetting.
    $transport->duringSend = function () use ($wedding): void {
        DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    };
    app()->instance(GuestRemovalTransport::class, $transport);

    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

    $intent->refresh();
    expect($transport->sent)->toBe(1)
        ->and($intent->state)->toBe('processing')
        ->and($intent->provider_reference)->toBeNull();
});

test('Timeline D: retry and sweep after a reset never resend obsolete removal work', function () {
    [$owner, $wedding, $guest, $intent] = workerSafetyContext('d-retry');
    $transport = new RecordingRemovalTransport;
    app()->instance(GuestRemovalTransport::class, $transport);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->artisan('guests:dispatch-removals')->assertSuccessful();
    $this->artisan('guests:dispatch-removals')->assertSuccessful();

    expect($transport->sent)->toBe(0);
    expect(GuestMessageDelivery::query()->count())->toBe(0);
});

test('Timeline E: an OTP delivery racing a reset preserves the committed budget and grants no authority', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Worker OTP Wedding',
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    $transport = new HookedGuestOtpTransport;
    $transport->duringSend = fn () => app(ResetWedding::class)->handle($owner->fresh(), $wedding->fresh(), '1');
    app()->instance(GuestOtpTransport::class, $transport);

    $reservationsBefore = DB::table('guest_otp_request_reservations')->count();
    $result = app(IssueGuestPhoneChallenge::class)->handle($wedding, $credential['token'], '081234567890', 'binding', 'initial', '127.0.0.1', '1');

    expect($transport->sent)->toHaveCount(1);
    expect(PhoneVerificationChallenge::query()->count())->toBe(0);
    expect(DB::table('guest_otp_request_reservations')->count())->toBe($reservationsBefore + 1); // budget preserved
    expect((string) DB::table('weddings')->where('id', $wedding->id)->value('planning_cycle_version'))->toBe('2');
    // The obsolete code cannot authorize anything in the new cycle.
    expect(fn () => app(VerifyGuestPhone::class)->handle($wedding->fresh(), $credential['token'], $result['challenge_id'], 'binding', 'initial', '012345', '1'))->toThrow(StaleWeddingCycle::class);
});

test('Timeline E2: a reset committed before issuance refuses to spend any budget', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Worker OTP Refused',
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    $transport = new HookedGuestOtpTransport;
    app()->instance(GuestOtpTransport::class, $transport);

    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $reservationsBefore = DB::table('guest_otp_request_reservations')->count();

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding->fresh(), $credential['token'], '081234567890', 'binding', 'initial', '127.0.0.1', '1'))->toThrow(StaleWeddingCycle::class);
    expect($transport->sent)->toHaveCount(0);
    expect(DB::table('guest_otp_request_reservations')->count())->toBe($reservationsBefore);
});

test('Timeline E3: an OTP whose cycle moves between commit and delivery is suppressed before any send', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Worker OTP Suppressed',
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    $transport = new HookedGuestOtpTransport;
    app()->instance(GuestOtpTransport::class, $transport);

    // Flip the cycle after the issuance transaction commits but before the delivery re-check runs.
    $weddingsLocks = 0;
    DB::connection()->beforeExecuting(function (string $sql) use (&$weddingsLocks, $wedding): void {
        $lower = strtolower($sql);
        if (str_contains($sql, '`weddings`') && str_contains($lower, 'for update')) {
            $weddingsLocks++;
            if ($weddingsLocks === 2) {
                DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
            }
        }
    });

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $credential['token'], '081234567890', 'binding', 'initial', '127.0.0.1', '1'))->toThrow(HttpException::class, 'Code delivery could not be confirmed. Please retry after the cooldown.');

    expect($transport->sent)->toHaveCount(0);
    $challenge = PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->firstOrFail();
    expect($challenge->provider_reference)->toBe('suppressed');
    expect(DB::table('guest_otp_request_reservations')->count())->toBe(1); // budget preserved
});

test('Timeline F: purge keeps current-cycle authority and recent budgets while culling expired rows', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Worker Purge Wedding',
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $fresh = PhoneVerificationChallenge::factory()->for($wedding)->create(['issued_at' => now('UTC'), 'expires_at' => now('UTC')->addMinutes(5), 'provider_reference' => 'pending']);
    $stale = PhoneVerificationChallenge::factory()->for($wedding)->create(['issued_at' => now('UTC')->subHours(49), 'expires_at' => now('UTC')->subHours(48), 'provider_reference' => 'fake_accepted']);
    DB::table('guest_otp_request_reservations')->insert([
        ['wedding_key' => str_repeat('w', 64), 'phone_key' => str_repeat('a', 64), 'ip_key' => str_repeat('i', 64), 'reserved_at' => now('UTC')],
        ['wedding_key' => str_repeat('w', 64), 'phone_key' => str_repeat('b', 64), 'ip_key' => str_repeat('j', 64), 'reserved_at' => now('UTC')->subHours(49)],
    ]);

    $result = app(PurgeGuestVerification::class)->handle();

    expect(PhoneVerificationChallenge::query()->whereKey($fresh->id)->exists())->toBeTrue();
    expect(PhoneVerificationChallenge::query()->whereKey($stale->id)->exists())->toBeFalse();
    expect(DB::table('guest_otp_request_reservations')->where('phone_key', str_repeat('a', 64))->count())->toBe(1);
    expect(DB::table('guest_otp_request_reservations')->where('phone_key', str_repeat('b', 64))->count())->toBe(0);
    expect($result['reservations'])->toBeGreaterThanOrEqual(1);
});
