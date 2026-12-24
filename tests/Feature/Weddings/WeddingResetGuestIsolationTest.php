<?php

use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Weddings\ResetWedding;
use App\Models\Guest;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

require_once __DIR__.'/../../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../../Fixtures/GuestRsvpWorker.php';
require_once __DIR__.'/../../Fixtures/IsolatedGuestVerification.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

function guestResetIsolationContext(string $key): array
{
    $owner = User::factory()->create(['name' => "Reset Owner {$key}"]);
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => "Reset Wedding {$key}",
        'wedding_date' => '2026-11-30',
        'wedding_end_date' => '2026-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
        'initial_guest_count' => 2,
        'rsvp_capacity_enabled' => true,
        'rsvp_capacity' => 2,
        'rsvp_max_pax' => 2,
        'rsvp_deadline_days_before' => 15,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);

    return [$owner, $wedding, $credential['token']];
}

function guestResetIsolationEnter(TestCase $test, string $token): void
{
    $test->get(route('guest-invitations.show', $token));
}

function guestResetIsolationIssue(TestCase $test, string $phone = '081234567890', string $purpose = 'initial'): string
{
    $issued = $test->postJson(route('guest-phone-challenges.store'), ['phone_number' => $phone, 'purpose' => $purpose]);
    $issued->assertOk()->assertJsonMissingPath('code');

    return $issued->json('challenge_id');
}

function guestResetIsolationVerifyChallenge(TestCase $test, string $challengeId): void
{
    $code = app(GuestOtpTransport::class)->sent($challengeId)['code'];
    $test->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $challengeId, 'code' => $code])
        ->assertOk()->assertJsonPath('state', 'verified')->assertJsonMissingPath('proof');
}

function guestResetNewCycleToken(User $owner, Wedding $wedding): string
{
    DB::table('weddings')->where('id', $wedding->id)->update(['onboarding_status' => 'completed']);
    $generation = (int) $wedding->fresh()->guest_invitation_generation;

    return app(ManageGuestInvitation::class)->handle($owner, $wedding->fresh(), 'regenerate', $generation)['token'];
}

test('a reset Wedding rejects the previous public entry, read and challenge authority', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('entry');
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    $code = app(GuestOtpTransport::class)->sent($challengeId)['code'];

    $result = app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect($result['outcome'])->toBe('reset');

    // Cookie present but bound to the previous cycle: every live entry point rejects under the locked re-check.
    $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertStatus(409);
    $this->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $challengeId, 'code' => $code])->assertStatus(409);
    // Own-response read requires a verified proof, which no longer exists: rejected before any lock.
    $this->getJson(route('guest-rsvp.own'))->assertStatus(403);
    // Store requires a verified proof, which no longer exists: rejected before any lock.
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest Cycle Guest',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertStatus(403);

    // Rendering the public page is truthful and forgets the dead cookie.
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')->where('invitation.state', 'unavailable'));
    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertStatus(404);
    expect(PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect(DB::table('guest_otp_request_reservations')->count())->toBe(1); // pre-reset reservation retained; no new one issued
});

test('the previous proof, response read and write authority are stale after a reset even with the same phone', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('authority');
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);

    $result = app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect($result['outcome'])->toBe('reset');

    // Read authority: the old proof/challenge/session tuple is no longer valid.
    $this->getJson(route('guest-rsvp.own'))->assertStatus(409)->assertJsonMissingPath('masked_phone')->assertJsonMissingPath('attendance_status');

    // Write authority: the old cookie cannot submit against the new cycle boundary.
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest One',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertStatus(409);

    expect(DB::table('rsvps')->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('a committed response before the reset is erased with the previous cycle', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('commit-first');
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);

    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest One',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertRedirect(route('guest-rsvp.show', absolute: false))->assertSessionHas('guest_rsvp_status', 'accepted');
    expect(Rsvp::query()->count())->toBe(1)->and(Guest::query()->count())->toBe(1);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect(Rsvp::query()->count())->toBe(0)->and(Guest::query()->count())->toBe(0);
});

test('a stale operation id cannot resurrect authority or consume capacity after a reset', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('replay');
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);
    $operation = (string) Str::uuid();
    $input = ['challenge_id' => $challengeId, 'operation_id' => $operation, 'name' => 'Guest One', 'attendance_status' => 'hadir', 'pax_confirmed' => 2];
    $this->post(route('guest-rsvp.store'), $input)->assertSessionHas('guest_rsvp_status', 'accepted');
    expect(Rsvp::query()->count())->toBe(1);

    app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect(Rsvp::query()->count())->toBe(0)->and(Guest::query()->count())->toBe(0);

    // The same operation id from the previous cycle is meaningless and creates nothing.
    $this->post(route('guest-rsvp.store'), $input)->assertStatus(409);
    expect(Rsvp::query()->count())->toBe(0)->and(Guest::query()->count())->toBe(0);
});

test('the same phone in a new cycle produces a new identity without inherited authority or reservation', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('same-phone');
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);
    // Make the previous cycle hold an embedded reservation that a bug could otherwise double-count.
    Guest::query()->where('wedding_id', $wedding->id)->update(['requires_reconfirmation' => true, 'reconfirmation_reserved_pax' => 2, 'moderation_version' => 1, 'reconfirmation_generation' => 1, 'reconfirmation_issued_at' => now('UTC'), 'reconfirmation_expires_at' => now('UTC')->addHours(2)]);
    $previousGuestId = Guest::query()->where('wedding_id', $wedding->id)->value('id');

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);

    $newToken = guestResetNewCycleToken($owner, $wedding);
    guestResetIsolationEnter($this, $newToken);
    $newChallenge = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $newChallenge);
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $newChallenge,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest Same Phone',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertSessionHas('guest_rsvp_status', 'accepted');

    $newGuest = Guest::query()->where('wedding_id', $wedding->id)->sole();
    expect($newGuest->id)->not->toBe($previousGuestId)
        ->and($newGuest->reconfirmation_reserved_pax)->toBeNull()
        ->and($newGuest->requires_reconfirmation)->toBeFalse()
        ->and($newGuest->phone_normalized)->toBe('+6281234567890');
    // New-cycle capacity is not reduced by the erased previous reservation.
    expect(Rsvp::query()->where('guest_id', $newGuest->id)->value('pax_confirmed'))->toBe(2);
});

test('a reconfirmation grant from the previous cycle cannot be consumed after the reset', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('grant');
    // Build the exact pending-reconfirmation state the restore flow produces.
    $guest = Guest::factory()->verified('+6281234567890')->for($wedding)->create(['name' => 'Pending Reconfirm']);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'remove', 'NOT_RECOGNIZED');
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'restore');

    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this, '081234567890', 'reconfirm');
    guestResetIsolationVerifyChallenge($this, $challengeId);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->post(route('guest-rsvp.reconfirm'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertStatus(409);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
    expect(Rsvp::query()->count())->toBe(0);
});

test('a fresh new-cycle invitation link works end to end while the previous link stays dead', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('fresh-link');
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $newToken = guestResetNewCycleToken($owner, $wedding);
    expect($newToken)->not->toBe($token);

    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')->where('invitation.state', 'unavailable'));

    guestResetIsolationEnter($this, $newToken);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest Fresh Link',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 1,
    ])->assertSessionHas('guest_rsvp_status', 'accepted');
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')->where('invitation.state', 'open'));
});

test('the previous invitation stays dead even after a completed re-onboarding cycle', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('still-dead');
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $newToken = guestResetNewCycleToken($owner, $wedding);

    // Complete the new cycle, then confirm the previous link still cannot enter.
    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')->where('invitation.state', 'unavailable'));
    expect($newToken)->not->toBe($token);
});

test('account sessions survive a reset while the previous Guest cookie is discarded', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('account-session');
    DB::table('sessions')->insert(['id' => 'account-session-row', 'user_id' => $owner->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Pest', 'payload' => 'payload', 'last_activity' => now()->timestamp]);
    $this->actingAs($owner);
    guestResetIsolationEnter($this, $token);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect($this->app['auth']->guard('web')->id())->toBe($owner->id);
    expect(DB::table('sessions')->where('id', 'account-session-row')->exists())->toBeTrue();
    $this->get(route('dashboard'))->assertOk(); // session still authenticates; not bounced to login
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')->where('invitation.state', 'unavailable'));
});

test('RSVP commits before reset are erased while a reset-first write is rejected with no rows', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('race-order');

    // RSVP committed first: the subsequent reset erases it completely.
    guestResetIsolationEnter($this, $token);
    $challengeId = guestResetIsolationIssue($this);
    guestResetIsolationVerifyChallenge($this, $challengeId);
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => $challengeId,
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest Race Order',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertSessionHas('guest_rsvp_status', 'accepted');
    expect(Rsvp::query()->count())->toBe(1);

    app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect(Rsvp::query()->count())->toBe(0)->and(Guest::query()->count())->toBe(0);

    // Reset won: no public write can happen now.
    $this->post(route('guest-rsvp.store'), [
        'challenge_id' => (string) Str::uuid(),
        'operation_id' => (string) Str::uuid(),
        'name' => 'Guest',
        'attendance_status' => 'hadir',
        'pax_confirmed' => 2,
    ])->assertStatus(409);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('two independent connections: a stale RSVP write waiting on the root loses to the reset commit', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('race-two');
    [$challenge, $proof] = guestVerifiedProof($wedding, 'initial', '+6281234567890');

    DB::beginTransaction();
    $worker = null;
    try {
        $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
        $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

        $worker = guestRsvpWorker('submit', $wedding, [
            'token' => $token,
            'challenge' => $challenge->id,
            'proof' => $proof,
            'operation' => (string) Str::uuid(),
            'input' => ['name' => 'Race Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 2],
        ]);

        app(ResetWedding::class)->handle($lockedOwner, $lockedWedding, '1');
        DB::commit();
    } catch (Throwable $exception) {
        DB::rollBack();
        $worker?->stop();

        throw $exception;
    }

    $worker->wait();
    expect($worker->getExitCode())->toBe(0, $worker->getOutput().$worker->getErrorOutput())
        ->and($worker->getOutput())->toContain('RESULT:stale');
    expect(Rsvp::query()->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('two independent connections: a stale verification waiting on the root loses to the reset commit', function () {
    [$owner, $wedding, $token] = guestResetIsolationContext('race-verify');
    $challenge = guestPhoneChallenge($wedding, 'initial', '+6281234567890', 'guest-session', '012345');

    DB::beginTransaction();
    $worker = null;
    try {
        $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
        $lockedWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);

        $worker = guestRsvpWorker('verify', $wedding, [
            'token' => $token,
            'challenge' => $challenge->id,
        ]);

        app(ResetWedding::class)->handle($lockedOwner, $lockedWedding, '1');
        DB::commit();
    } catch (Throwable $exception) {
        DB::rollBack();
        $worker?->stop();

        throw $exception;
    }

    $worker->wait();
    expect($worker->getExitCode())->toBe(0, $worker->getOutput().$worker->getErrorOutput())
        ->and($worker->getOutput())->toContain('RESULT:stale');
    expect(PhoneVerificationChallenge::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('reset leaves another Wedding and its public authority untouched', function () {
    [$ownerA, $weddingA, $tokenA] = guestResetIsolationContext('isolation-a');
    [$ownerB, $weddingB, $tokenB] = guestResetIsolationContext('isolation-b');
    guestResetIsolationEnter($this, $tokenB);
    $challengeB = guestResetIsolationIssue($this);
    $snapshotB = [
        'guests' => Guest::query()->where('wedding_id', $weddingB->id)->count(),
        'rsvps' => Rsvp::query()->whereIn('guest_id', Guest::query()->where('wedding_id', $weddingB->id)->select('id'))->count(),
        'challenges' => PhoneVerificationChallenge::query()->where('wedding_id', $weddingB->id)->count(),
        'member' => WeddingMember::query()->where('wedding_id', $weddingB->id)->where('role', 'member')->count(),
        'invitation' => DB::table('weddings')->where('id', $weddingB->id)->value('guest_invitation_generation'),
    ];

    app(ResetWedding::class)->handle($ownerA, $weddingA, '1');

    expect(Guest::query()->where('wedding_id', $weddingA->id)->count())->toBe(0);
    expect(Guest::query()->where('wedding_id', $weddingB->id)->count())->toBe($snapshotB['guests']);
    expect(Rsvp::query()->whereIn('guest_id', Guest::query()->where('wedding_id', $weddingB->id)->select('id'))->count())->toBe($snapshotB['rsvps']);
    expect(PhoneVerificationChallenge::query()->where('wedding_id', $weddingB->id)->count())->toBe($snapshotB['challenges']);
    expect(WeddingMember::query()->where('wedding_id', $weddingB->id)->where('role', 'member')->count())->toBe($snapshotB['member']);
    expect(DB::table('weddings')->where('id', $weddingB->id)->value('guest_invitation_generation'))->toBe($snapshotB['invitation']);
    $this->get(route('guest-invitations.show', $tokenB))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $this->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $challengeB, 'code' => '012345'])->assertStatus(422);
});
