<?php

use App\Actions\Guests\GuestRemovalReasons;
use App\Actions\Guests\GuestRemovalTransport;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\MetaGuestRemovalTransport;
use App\Actions\Guests\ProcessGuestRemovalDelivery;
use App\Jobs\DeliverGuestRemoval;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
class SimulatedRemovalTransport extends GuestRemovalTransport
{
    public int $sent = 0;

    public ?Closure $duringSend = null;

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
        expect(DB::transactionLevel())->toBe(0);
        $this->sent++;
        if ($this->duringSend) {
            ($this->duringSend)();
        }

        return 'fake-ack';
    }
}
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});
/** @return array{User,Wedding,Guest,GuestMessageDelivery} */
function removalDeliveryContext(): array
{
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'NOT_RECOGNIZED');

    return [$o, $w, $g, GuestMessageDelivery::query()->where('guest_id', $g->id)->firstOrFail()];
}
test('removal catalogue preserves exact controlled labels and outgoing text', function () {
    expect(app(GuestRemovalReasons::class)->all())->toBe([
        'NOT_RECOGNIZED' => ['label' => 'Tidak teridentifikasi sebagai tamu undangan', 'message' => 'Pendaftaran Anda belum dapat dikonfirmasi sebagai bagian dari undangan penyelenggara.'],
        'UNCLEAR_IDENTITY' => ['label' => 'Informasi nama/identitas tidak jelas', 'message' => 'Informasi identitas pada pendaftaran Anda belum cukup jelas untuk dikonfirmasi oleh penyelenggara.'],
        'DUPLICATE_ENTRY' => ['label' => 'Pendaftaran duplikat', 'message' => 'Pendaftaran ini dibatalkan karena teridentifikasi sebagai duplikasi dari pendaftaran lainnya.'],
        'ADMIN_CORRECTION' => ['label' => 'Koreksi administratif penyelenggara', 'message' => 'Konfirmasi kehadiran Anda dibatalkan karena penyesuaian administrasi oleh penyelenggara.'],
    ]);
});
test('disabled transport retains durable not configured evidence and duplicate removal creates no new intent', function () {
    [$o,$w,$g,$intent] = removalDeliveryContext();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'NOT_RECOGNIZED');
    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
    expect($intent->fresh()->state)->toBe('not_configured')->and($intent->fresh()->delivered_at)->toBeNull()->and($g->messageDeliveries()->count())->toBe(1);
});
test('restoration suppresses stale unknown or pending intent without transport', function (string $state) {
    [$o,$w,$g,$intent] = removalDeliveryContext();
    $intent->forceFill(['state' => $state])->saveOrFail();
    app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');
    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
    expect($intent->fresh()->state)->toBe('suppressed')->and($g->fresh()->requires_reconfirmation)->toBeTrue();
})->with(['pending', 'unknown']);
test('processing claims expire into unknown outcome and never blindly resend', function () {
    [,,,$intent] = removalDeliveryContext();
    $intent->forceFill(['state' => 'processing', 'attempts' => 1, 'claimed_until' => now()->subSecond()])->saveOrFail();
    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
    expect($intent->fresh()->state)->toBe('unknown')->and($intent->fresh()->attempts)->toBe(1);
    app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
    expect($intent->fresh()->attempts)->toBe(1);
});
test('simulation transport executes outside locks suppresses duplicates and never claims delivered', function () {
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    try {
        [$o,$w,$g] = guestRsvpContext();
        $g = Guest::factory()->verified()->for($w)->create();
        $transport = new SimulatedRemovalTransport;
        app()->instance(GuestRemovalTransport::class, $transport);
        app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'ADMIN_CORRECTION');
        $intent = GuestMessageDelivery::query()->where('guest_id', $g->id)->firstOrFail();
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
        expect($intent->fresh()->state)->toBe('simulated');
        expect($transport->sent)->toBe(1)->and($intent->fresh()->state)->toBe('simulated')->and($intent->fresh()->delivered_at)->toBeNull()->and($intent->fresh()->accepted_at)->toBeNull();
    } finally {
        IsolatedGuestVerification::close();
    }
});
test('restore in accepted check to send gap preserves truthful simulation outcome and does not recall', function () {
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    try {
        [$o,$w] = guestRsvpContext();
        $g = Guest::factory()->verified()->for($w)->create();
        $transport = new SimulatedRemovalTransport;
        app()->instance(GuestRemovalTransport::class, $transport);
        $transport->duringSend = fn () => app(ManageGuestModeration::class)->handle($o, $w, $g, 'restore');
        app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'ADMIN_CORRECTION');
        $intent = GuestMessageDelivery::query()->where('guest_id', $g->id)->firstOrFail();
        expect($intent->fresh()->state)->toBe('simulated');
        expect($transport->sent)->toBe(1)->and($g->fresh()->removed_at)->toBeNull()->and($intent->fresh()->state)->toBe('simulated');
    } finally {
        IsolatedGuestVerification::close();
    }
});

test('post commit dispatch waits for outer commit and missed wakeups remain recoverable', function () {
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    Queue::fake([DeliverGuestRemoval::class]);
    try {
        [$o,$w] = guestRsvpContext();
        $g = Guest::factory()->verified()->for($w)->create();
        DB::beginTransaction();
        app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'ADMIN_CORRECTION');
        Queue::assertNothingPushed();
        DB::commit();
        $intent = GuestMessageDelivery::query()->where('guest_id', $g->id)->firstOrFail();
        Queue::assertPushed(DeliverGuestRemoval::class, fn ($job) => $job->intentId === $intent->id);
        expect($intent->state)->toBe('pending');
        $this->artisan('guests:dispatch-removals')->assertSuccessful();
        Queue::assertPushed(DeliverGuestRemoval::class, 2);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }IsolatedGuestVerification::close();
    }
});
test('uncertain acceptance is retained without blind retry and production rejects simulated transport', function (string $mode) {
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    Queue::fake([DeliverGuestRemoval::class]);
    try {
        [$o,$w,$g,$intent] = removalDeliveryContext();
        $transport = new SimulatedRemovalTransport;
        app()->instance(GuestRemovalTransport::class, $transport);
        if ($mode === 'production') {
            app()->instance('env', 'production');
        } else {
            $transport->duringSend = fn () => throw new RuntimeException('Uncertain acceptance');
        }
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
        expect($intent->fresh()->state)->toBe($mode === 'production' ? 'not_configured' : 'unknown')->and($transport->sent)->toBe($mode === 'production' ? 0 : 1)->and($intent->fresh()->delivered_at)->toBeNull();
    } finally {
        app()->instance('env', 'testing');
        IsolatedGuestVerification::close();
    }
})->with(['unknown', 'production']);

test('remove intent delivers once through the meta transport with the provider reference recorded', function () {
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    try {
        config(['services.whatsapp.version' => 'v23.0', 'services.whatsapp.phone_number_id' => '123456789012345',
            'services.whatsapp.access_token' => 'test-system-user-token', 'services.whatsapp.language_code' => 'id',
            'services.whatsapp.otp_template' => 'otp_verification', 'services.whatsapp.removal_template' => 'removal_notice',
            'services.whatsapp.timeout_seconds' => 10]);
        Http::fake(['*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.REMOVAL42']]], 200)]);
        [$o, $w] = guestRsvpContext();
        $g = Guest::factory()->verified()->for($w)->create();
        app()->instance(GuestRemovalTransport::class, new MetaGuestRemovalTransport);

        app(ManageGuestModeration::class)->handle($o, $w, $g, 'remove', 'ADMIN_CORRECTION');
        $intent = GuestMessageDelivery::query()->where('guest_id', $g->id)->sole();
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);
        app(ProcessGuestRemovalDelivery::class)->handle($intent->id);

        expect($intent->fresh()->state)->toBe('accepted')
            ->and($intent->fresh()->provider_reference)->toBe('wamid.REMOVAL42')
            ->and($intent->fresh()->accepted_at)->not->toBeNull()
            ->and($intent->fresh()->delivered_at)->toBeNull();
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            expect($request['template']['name'])->toBe('removal_notice')
                ->and($request['template']['components'][0]['parameters'][0]['text'])->not->toContain('628')
                ->and($request['to'])->toBe('6281234567890');

            return true;
        });
    } finally {
        IsolatedGuestVerification::close();
    }
});
