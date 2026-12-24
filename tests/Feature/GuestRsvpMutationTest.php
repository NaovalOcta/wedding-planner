<?php

use App\Actions\Guests\ChangeGuestRsvp;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\SubmitGuestRsvp;
use App\Actions\Guests\VerifyGuestPhone;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\Wedding;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

test('R01 R02 initial responses atomically create verified identity and one response with exact timestamps', function (string $attendance, int $pax) {
    [, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);

    $result = app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => $attendance, 'pax_confirmed' => $pax], '1');

    expect($result)->toBe(['state' => 'accepted', 'attendance_status' => $attendance, 'pax_confirmed' => $pax,
        'change_count' => 0, 'responded_at' => '2026-10-23T10:00:00+00:00', 'confirmed_at' => '2026-10-23T10:00:00+00:00']);
    $this->assertDatabaseHas('guests', ['wedding_id' => $wedding->id, 'name' => 'Guest', 'phone_normalized' => '+6281234567890', 'phone_verified_at' => '2026-10-23 10:00:00']);
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 1);
    expect($challenge->fresh()->consumed_at)->not->toBeNull();
})->with([['hadir', 1], ['hadir', 2], ['tidak_hadir', 0]]);

test('C05 malformed attendance pax and unsupported internal inputs leave no partial state', function (array $input) {
    [, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', ...$input], '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 0);
    $this->assertDatabaseCount('rsvps', 0);
    expect($challenge->fresh()->consumed_at)->toBeNull();
})->with([
    [['attendance_status' => 'hadir', 'pax_confirmed' => 0]], [['attendance_status' => 'hadir', 'pax_confirmed' => -1]],
    [['attendance_status' => 'hadir', 'pax_confirmed' => 3]], [['attendance_status' => 'hadir', 'pax_confirmed' => null]],
    [['attendance_status' => 'hadir', 'pax_confirmed' => 1.5]], [['attendance_status' => 'hadir', 'pax_confirmed' => '1']],
    [['attendance_status' => 'hadir']], [['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 1]],
    [['attendance_status' => 'belum_rsvp', 'pax_confirmed' => 0]], [['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0]],
    [['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'phone_normalized' => '+6281234567891']],
]);

test('I05 a verified identity without response is reused and an existing response never becomes an implicit edit', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original name']);
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $input = ['name' => 'New name', 'attendance_status' => 'hadir', 'pax_confirmed' => 1];
    app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1');
    [$other, $otherProof] = guestVerifiedProof($wedding);

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $other->id, $otherProof, 'guest-session', (string) Str::uuid(), $input, '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 1);
    expect($guest->fresh()->name)->toBe('Original name');
    expect($other->fresh()->consumed_at)->toBeNull();
});

test('I06 I09 removed pending and unverified canonical identities cannot be claimed', function (string $condition) {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    match ($condition) {
        'removed' => $guest->forceFill(['removed_at' => now(), 'moderation_version' => 1])->saveOrFail(),
        'pending' => $guest->forceFill(['requires_reconfirmation' => true, 'moderation_version' => 2])->saveOrFail(),
        'unverified' => $guest->forceFill(['phone_verified_at' => null])->saveOrFail(),
    };
    [$challenge, $proof] = guestVerifiedProof($wedding);

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 0);
    expect($challenge->fresh()->consumed_at)->toBeNull();
})->with(['removed', 'pending', 'unverified']);

test('I09 an equivalent unnormalized legacy contact is not silently duplicated or taken over', function () {
    [, $wedding, $token] = guestRsvpContext();
    $legacy = Guest::factory()->for($wedding)->create(['phone_number' => '081234567890']);
    [$challenge, $proof] = guestVerifiedProof($wedding);

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    expect($legacy->fresh()->phone_normalized)->toBeNull();
    expect($legacy->fresh()->phone_verified_at)->toBeNull();
    $this->assertDatabaseCount('guests', 1);
});

test('R03 R04 real change uses the same response once while no-op preserves allowance and both times', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $this->travel(60)->seconds();
    [$noop, $noopProof] = guestVerifiedProof($wedding, 'change', version: 0);
    $unchanged = app(ChangeGuestRsvp::class)->handle($wedding, $token, $noop->id, $noopProof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2], '1');
    expect($unchanged['state'])->toBe('unchanged');
    expect($response->fresh()->change_count)->toBe(0);
    expect($response->fresh()->responded_at->toIso8601String())->toBe('2026-10-23T10:00:00+00:00');
    expect($response->fresh()->confirmed_at->toIso8601String())->toBe('2026-10-23T10:00:00+00:00');
    [$challenge, $proof] = guestVerifiedProof($wedding, 'change', version: 0);

    $changed = app(ChangeGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0], '1');

    expect($changed)->toMatchArray(['state' => 'accepted', 'change_count' => 1, 'responded_at' => '2026-10-23T10:01:00+00:00', 'confirmed_at' => '2026-10-23T10:01:00+00:00']);
    $this->assertDatabaseCount('rsvps', 1);
    [$second, $secondProof] = guestVerifiedProof($wedding, 'change', version: 0);
    expect(fn () => app(ChangeGuestRsvp::class)->handle($wedding, $token, $second->id, $secondProof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    expect($second->fresh()->consumed_at)->toBeNull();
    expect($response->fresh()->change_count)->toBe(1);
});

test('R10 identical committed operation recovers after rotation without a new mutation', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $operation = (string) Str::uuid();
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 2];
    $accepted = app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', $operation, $input, '1');
    app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1);
    $this->travel(599)->seconds();

    $recovered = app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', $operation, $input, '1');

    expect($recovered)->toBe(['state' => 'recovered', ...array_diff_key($accepted, ['state' => true])]);
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 1);
    expect(Rsvp::query()->sole()->change_count)->toBe(0);
    $this->travel(1)->seconds();
    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', $operation, $input, '1'))->toThrow(ValidationException::class);
});

test('R07 I03 wrong proof scope expired authority and changed-payload recovery are refused', function (string $condition) {
    [$owner, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1];
    $operation = (string) Str::uuid();
    $session = 'guest-session';
    match ($condition) {
        'session' => $session = 'foreign-session', 'proof' => $proof = str_repeat('x', 43),
        'wedding' => $wedding = Wedding::factory()->create(),
        'purpose' => $challenge->forceFill(['purpose' => 'change'])->saveOrFail(),
        'expired' => $this->travel(600)->seconds(),
        'rotated' => $token = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'regenerate', 1)['token'],
        'payload' => (function () use ($wedding, $token, $challenge, $proof, $session, $operation, &$input): void {
            app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, $session, $operation, $input, '1');
            $input['pax_confirmed'] = 2;
        })(),
    };

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, $session, $operation, $input, '1'))->toThrow(ValidationException::class);
    expect(Rsvp::query()->count())->toBe($condition === 'payload' ? 1 : 0);
})->with(['session', 'proof', 'wedding', 'purpose', 'expired', 'rotated', 'payload']);

test('C01 C02 C03 C04 current capacity is independent of initial guest estimate and rejects whole oversize groups', function (bool $enabled, int $capacity, int $pax, bool $allowed) {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['initial_guest_count' => 1, 'rsvp_capacity_enabled' => $enabled, 'rsvp_capacity' => $capacity])->saveOrFail();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => $pax];

    if ($allowed) {
        app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1');
        expect(Rsvp::query()->sole()->pax_confirmed)->toBe($pax);
    } else {
        expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), $input, '1'))->toThrow(ValidationException::class);
        $this->assertDatabaseCount('guests', 0);
        expect($challenge->fresh()->consumed_at)->toBeNull();
    }
})->with([[false, 1, 2, true], [true, 2, 2, true], [true, 1, 2, false]]);

test('C06 C07 active capacity uses current target delta and ignores dormant responses', function () {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0]);
    $dormant = Guest::factory()->verified('+6281234567891')->removed()->for($wedding)->create();
    Rsvp::factory()->for($dormant)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    [$challenge, $proof] = guestVerifiedProof($wedding, 'change', version: 0);

    app(ChangeGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 2], '1');

    expect($response->fresh()->pax_confirmed)->toBe(2);
    expect($response->fresh()->change_count)->toBe(1);
});

test('R09 domain persistence failure rolls back Guest response and proof together', function (string $failure) {
    [, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $event = 'eloquent.saving: '.match ($failure) {
        'guest' => Guest::class, 'rsvp' => Rsvp::class, 'proof' => PhoneVerificationChallenge::class
    };
    $dispatcher = clone app('events');
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Injected persistence failure.');
    });
    try {
        expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(RuntimeException::class);
        $this->assertDatabaseCount('guests', 0);
        $this->assertDatabaseCount('rsvps', 0);
        expect($challenge->fresh()->consumed_at)->toBeNull();
    } finally {
        app('events')->forget($event);
        foreach ($dispatcher->getRawListeners()[$event] ?? [] as $listener) {
            app('events')->listen($event, $listener);
        }
    }
})->with(['guest', 'rsvp', 'proof']);

test('I01 R01 real phone verification supplies the one-use initial RSVP authority', function () {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);
    $verified = app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1');

    app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $verified['proof'], 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0], '1');

    expect($challenge->fresh()->consumed_at)->not->toBeNull();
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 1);
});

test('R10 operation identifiers cannot authorize another challenge or expose database errors', function () {
    [, $wedding, $token] = guestRsvpContext();
    [$first, $firstProof] = guestVerifiedProof($wedding);
    [$second, $secondProof] = guestVerifiedProof($wedding, phone: '+6281234567891');
    $operation = (string) Str::uuid();
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1];
    app(SubmitGuestRsvp::class)->handle($wedding, $token, $first->id, $firstProof, 'guest-session', $operation, $input, '1');

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $second->id, $secondProof, 'guest-session', $operation, $input, '1'))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 1);
    expect($second->fresh()->consumed_at)->toBeNull();
});

test('R10 current moderation checks also apply to recovery of a committed operation', function () {
    [, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $operation = (string) Str::uuid();
    $input = ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1];
    app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', $operation, $input, '1');
    $guest = Guest::query()->sole();
    $guest->forceFill(['removed_at' => now(), 'moderation_version' => 1])->saveOrFail();

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', $operation, $input, '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('rsvps', 1);
});

test('R09 model persistence veto rolls back identity response and consumed proof', function (string $model) {
    [, $wedding, $token] = guestRsvpContext();
    [$challenge, $proof] = guestVerifiedProof($wedding);
    $event = 'eloquent.saving: '.$model;
    app('events')->listen($event, fn (): bool => false);
    try {
        expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(RuntimeException::class);
        $this->assertDatabaseCount('guests', 0);
        $this->assertDatabaseCount('rsvps', 0);
        expect($challenge->fresh()->consumed_at)->toBeNull();
    } finally {
        app('events')->forget($event);
    }
})->with([Guest::class, Rsvp::class, PhoneVerificationChallenge::class]);

test('C03 C07 full capacity rejects a change and preserves the existing response and proof', function () {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 2])->saveOrFail();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0, 'change_count' => 0]);
    $occupant = Guest::factory()->verified('+6281234567891')->for($wedding)->create();
    Rsvp::factory()->for($occupant)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    [$challenge, $proof] = guestVerifiedProof($wedding, 'change', version: 0);

    expect(fn () => app(ChangeGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    expect($response->fresh()->pax_confirmed)->toBe(0);
    expect($response->fresh()->change_count)->toBe(0);
    expect($challenge->fresh()->consumed_at)->toBeNull();
});

test('C03 Tidak Hadir remains possible with a zero capacity ceiling', function () {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['rsvp_capacity_enabled' => true, 'rsvp_capacity' => 0])->saveOrFail();
    [$challenge, $proof] = guestVerifiedProof($wedding);

    app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0], '1');

    expect(Rsvp::query()->sole()->pax_confirmed)->toBe(0);
});

test('I09 unresolved legacy contacts gate initial identity creation without fabricating ownership', function (?string $contact) {
    [, $wedding, $token] = guestRsvpContext();
    Guest::factory()->for($wedding)->create(['phone_number' => $contact]);
    [$challenge, $proof] = guestVerifiedProof($wedding);

    expect(fn () => app(SubmitGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('guests', 1);
    $this->assertDatabaseCount('rsvps', 0);
})->with([null, 'unresolved phone']);

test('R04 an authorized no-op remains harmless after the ordinary change allowance is spent', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 1, 'responded_at' => now()->subMinute(), 'confirmed_at' => now()->subMinute()]);
    $original = $response->fresh()->getRawOriginal();
    [$challenge, $proof] = guestVerifiedProof($wedding, 'change', version: 0);

    $result = app(ChangeGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1');

    expect($result['state'])->toBe('unchanged');
    expect($response->fresh()->getRawOriginal())->toBe($original);
});

test('I09 ambiguous legacy response values cannot be silently rewritten as an ordinary change', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create(['attendance_status' => 'attending', 'pax_confirmed' => null, 'change_count' => 0]);
    [$challenge, $proof] = guestVerifiedProof($wedding, 'change', version: 0);

    expect(fn () => app(ChangeGuestRsvp::class)->handle($wedding, $token, $challenge->id, $proof, 'guest-session', (string) Str::uuid(), ['attendance_status' => 'hadir', 'pax_confirmed' => 1], '1'))->toThrow(ValidationException::class);
    expect($response->fresh()->attendance_status)->toBe('attending');
    expect($response->fresh()->pax_confirmed)->toBeNull();
    expect($challenge->fresh()->consumed_at)->toBeNull();
});
