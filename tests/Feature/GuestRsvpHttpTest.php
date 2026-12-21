<?php

use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\GuestReadData;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

function verifyGuestHttp(TestCase $test, string $phone = '081234567890', string $purpose = 'initial'): string
{
    $issued = $test->postJson(route('guest-phone-challenges.store'), ['phone_number' => $phone, 'purpose' => $purpose]);
    $issued->assertOk()->assertJsonMissingPath('code');
    $id = $issued->json('challenge_id');
    $code = app(GuestOtpTransport::class)->sent($id)['code'];
    $test->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $id, 'code' => $code])
        ->assertOk()->assertJsonPath('state', 'verified')->assertJsonMissingPath('proof');

    return $id;
}

test('L01 L08 Owner web Generate Copy and recovery disclose credentials only in protected explicit JSON', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['wedding_date' => '2026-11-30', 'wedding_end_date' => '2026-11-30']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $this->actingAs($owner);

    $generated = $this->postJson(route('weddings.guest-invitation.store', $wedding), ['expected_generation' => 0]);

    $generated->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertJsonStructure(['url', 'generation', 'expires_at'])->assertJsonPath('generation', 1);
    $url = $generated->json('url');
    $this->postJson(route('weddings.guest-invitation.copy', $wedding), ['expected_generation' => 1])->assertOk()->assertJsonPath('url', $url);
    $this->postJson(route('weddings.guest-invitation.copy', $wedding), ['expected_generation' => 1])->assertOk()->assertJsonPath('url', $url);
    $this->postJson(route('weddings.guest-invitation.regenerate', $wedding), ['expected_generation' => 0])->assertConflict()->assertJsonMissingPath('url');
    $rotated = $this->postJson(route('weddings.guest-invitation.regenerate', $wedding), ['expected_generation' => 1]);
    $rotated->assertOk()->assertJsonPath('generation', 2);
    expect($rotated->json('url'))->not->toBe($url);
    expect(json_encode(session()->all()))->not->toContain($url);
});

test('L08 management credential endpoints refuse Members and preserve existing unauthenticated web behavior', function () {
    [, $wedding] = guestRsvpContext();
    $this->post(route('weddings.guest-invitation.copy', $wedding), ['expected_generation' => 1])->assertRedirect(route('login.owner'));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);

    $this->actingAs($member)->postJson(route('weddings.guest-invitation.copy', $wedding), ['expected_generation' => 1])->assertForbidden()->assertJsonMissingPath('url');
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
});

test('L08 corrupt recovery material returns a truthful conflict and requires explicit regeneration', function () {
    [$owner, $wedding] = guestRsvpContext();
    DB::table('weddings')->where('id', $wedding->id)->update(['guest_invitation_token_encrypted' => 'corrupt']);
    $this->actingAs($owner)->postJson(route('weddings.guest-invitation.copy', $wedding), ['expected_generation' => 1])->assertConflict()->assertJsonMissingPath('url');
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);

    $this->postJson(route('weddings.guest-invitation.regenerate', $wedding), ['expected_generation' => 1])->assertOk()->assertJsonPath('generation', 2);
});

test('L07 D14 public routing exchanges the shared token and emits current allowlisted Wedding information', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $this->actingAs($owner)->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show'))
        ->assertHeader('Referrer-Policy', 'no-referrer');
    app(UpdateWedding::class)->handle($owner, $wedding, guestWeddingDates('2026-12-20', '2026-12-20'));

    $page = $this->get(route('guest-rsvp.show'));

    $page->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')
        ->where('invitation.state', 'open')->where('invitation.wedding.title', 'Current wedding')
        ->where('invitation.wedding.venue_address', 'Current address')->where('invitation.wedding.start_date', '2026-12-20')
        ->missing('auth')->missing('sidebarOpen')->missing('invitation.wedding.bride_name')->missing('invitation.wedding.description')
        ->missing('invitation.capacity')->missing('invitation.token')->missing('invitation.guests'));
    expect(json_encode($page->inertiaProps()))->not->toContain($token)->not->toContain($owner->email);
    expect(array_keys($page->inertiaProps('invitation.wedding')))->toHaveCount(6)->toContain('title', 'start_date', 'end_date', 'venue', 'venue_address', 'city');
    expect(session('guest_rsvp'))->not->toContain($token);
    IsolatedGuestVerification::assertCount($this, 'guests', 0);
});

test('L02 public View-Only retains event details while closing ordinary OTP and mutation authority', function () {
    [, $wedding, $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    $this->travelTo(now()->parse('2026-11-15 17:00:00 UTC'));

    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->component('guest-invitations/show')
        ->where('invitation.state', 'view_only')->where('invitation.can_submit', false)->where('invitation.wedding.title', $wedding->wedding_name));
    $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertUnprocessable()->assertJsonValidationErrors('wedding');
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
});

test('D03 inactive Owner public refusal preserves credential data and reactivation rechecks current expiry', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()])->saveOrFail();
    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show'));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'unavailable'));
    expect($wedding->fresh()->guest_invitation_invalidated_at)->toBeNull();
    $owner->forceFill(['account_status' => 'active', 'deactivated_at' => null])->saveOrFail();
    $this->get(route('guest-invitations.show', $token));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'open'));
    $this->travelTo(now()->parse('2026-11-30 17:00:00 UTC'));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'unavailable'));
});

test('D03 an inactive visiting Planner User can use the independent Guest flow but not management', function () {
    [, , $token] = guestRsvpContext();
    $visitor = User::factory()->create(['account_status' => 'deactivated', 'deactivated_at' => now()]);
    $this->actingAs($visitor)->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show'));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'open')->missing('auth'));

    verifyGuestHttp($this);

    $this->get(route('dashboard'))->assertRedirect(route('account.reactivate.show'));
    expect($visitor->fresh()->account_status->value)->toBe('deactivated');
});

test('D03 legacy onboarding and absent optional event location do not block valid public access', function () {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['onboarding_status' => 'incomplete', 'description' => null, 'venue' => '', 'address' => '', 'city' => ''])->saveOrFail();

    $this->get(route('guest-invitations.show', $token));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'open')->where('invitation.wedding.venue', null));
});

test('D03 a structurally invalid Wedding without a required title remains unavailable', function () {
    [, $wedding, $token] = guestRsvpContext();
    $wedding->forceFill(['wedding_name' => ''])->saveOrFail();

    $this->get(route('guest-invitations.show', $token));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->where('invitation.state', 'unavailable'));
    IsolatedGuestVerification::assertCount($this, 'guests', 0);
});

test('R01 R03 HTTP issuance verification initial submission and one change preserve domain invariants', function () {
    [, $wedding, $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    $id = verifyGuestHttp($this);
    $operation = (string) Str::uuid();
    $input = ['challenge_id' => $id, 'operation_id' => $operation, 'name' => 'Guest name', 'attendance_status' => 'hadir', 'pax_confirmed' => 2];

    $this->post(route('guest-rsvp.store'), $input)->assertRedirect(route('guest-rsvp.show'))->assertSessionHas('guest_rsvp_status', 'accepted');
    $this->post(route('guest-rsvp.store'), $input)->assertRedirect(route('guest-rsvp.show'))->assertSessionHas('guest_rsvp_status', 'recovered');
    $this->getJson(route('guest-rsvp.own'))->assertOk()->assertJsonPath('name', 'Guest name')->assertJsonPath('remaining_changes', 1)->assertJsonPath('can_change', false);
    $response = IsolatedGuestVerification::created(Rsvp::class)->sole();
    $this->travel(60)->seconds();
    $changeId = verifyGuestHttp($this, purpose: 'change');
    $this->patch(route('guest-rsvp.update'), ['challenge_id' => $changeId, 'operation_id' => (string) Str::uuid(), 'attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0])
        ->assertRedirect(route('guest-rsvp.show'))->assertSessionHas('guest_rsvp_status', 'accepted');
    expect($response->fresh()->change_count)->toBe(1);
    expect($response->fresh()->responded_at->toIso8601String())->toBe('2026-10-23T10:01:00+00:00');
    IsolatedGuestVerification::assertCount($this, 'guests', 1);
    IsolatedGuestVerification::assertCount($this, 'rsvps', 1);
    $this->travel(60)->seconds();
    $second = verifyGuestHttp($this, purpose: 'change');
    $this->patchJson(route('guest-rsvp.update'), ['challenge_id' => $second, 'operation_id' => (string) Str::uuid(), 'attendance_status' => 'hadir', 'pax_confirmed' => 1])->assertUnprocessable();
    expect($response->fresh()->change_count)->toBe(1);
});

test('D14 only the verified phone response is readable and raw credentials never leave the server session', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Own guest']);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1]);
    $other = Guest::factory()->verified('+6281234567891')->for($wedding)->create(['name' => 'Private other guest']);
    Rsvp::factory()->for($other)->create();
    $this->get(route('guest-invitations.show', $token));
    $this->getJson(route('guest-rsvp.own'))->assertForbidden();
    verifyGuestHttp($this, purpose: 'read');

    $response = $this->getJson(route('guest-rsvp.own', ['guest_id' => $other->id]));

    $response->assertOk()->assertJsonPath('name', 'Own guest')->assertJsonMissingPath('phone_normalized')->assertJsonMissingPath('guest_id')->assertJsonMissingPath('proof');
    expect(array_keys($response->json()))->toHaveCount(7)->toContain('name', 'masked_phone', 'attendance_status', 'pax_confirmed', 'remaining_changes', 'state', 'can_change');
    expect($response->getContent())->not->toContain('Private other guest')->not->toContain('+6281234567890');
    $this->travel(600)->seconds();
    $this->getJson(route('guest-rsvp.own'))->assertUnprocessable()->assertJsonValidationErrors('proof');
});

test('D14 a fresh read-only verification remains available after ordinary RSVP cutoff without authorizing changes', function () {
    [, $wedding, $token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    Rsvp::factory()->for($guest)->create();
    $this->get(route('guest-invitations.show', $token));
    $this->travelTo(now()->parse('2026-11-15 17:00:00 UTC'));

    $id = verifyGuestHttp($this, purpose: 'read');

    $this->getJson(route('guest-rsvp.own'))->assertOk()->assertJsonPath('can_change', false);
    $this->patchJson(route('guest-rsvp.update'), ['challenge_id' => $id, 'operation_id' => (string) Str::uuid(), 'attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0])->assertForbidden();
});

test('S03 stale challenges and unsupported fields fail without flashing codes proofs or phone input', function () {
    [, , $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    $issued = $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial']);
    $issued->assertOk();

    $this->post(route('guest-phone-challenges.verify'), ['challenge_id' => (string) Str::uuid(), 'code' => '999999'])->assertStatus(409);
    $this->post(route('guest-phone-challenges.verify'), ['challenge_id' => $issued->json('challenge_id'), 'code' => '01234x', 'proof' => 'forged'])
        ->assertRedirect(route('guest-rsvp.show'))->assertSessionHasErrors(['code', 'request']);
    expect(session()->getOldInput())->toBe([]);
    IsolatedGuestVerification::assertCount($this, 'guests', 0);
});

// The owner retains trustProxies(at: '*') because narrower proxy profiles did not
// work with ngrok (TD-024). Under that approved policy the forwarding header is
// authoritative, so this test documents the effective IP budget rather than the
// former direct-peer expectation.
test('the approved universal proxy policy uses the forwarding header as the IP budget', function () {
    [, , $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withHeader('X-Forwarded-For', '203.0.113.99')
        ->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertOk();
    $key = IsolatedGuestVerification::rows('guest_otp_request_reservations')->sole()->ip_key;

    expect($key)->toBe(hash_hmac('sha256', 'ip|203.0.113.99', Crypt::getKey()));
});

test('rate limiting remains bounded per trusted forwarded address under the approved proxy policy', function () {
    [, , $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));

    for ($index = 1; $index <= 30; $index++) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->withHeader('X-Forwarded-For', '203.0.113.99')
            ->postJson(route('guest-phone-challenges.store'), ['phone_number' => guestOtpPhone($index), 'purpose' => 'initial'])
            ->assertOk();
    }

    $blocked = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
        ->withHeader('X-Forwarded-For', '203.0.113.99')
        ->postJson(route('guest-phone-challenges.store'), ['phone_number' => guestOtpPhone(31), 'purpose' => 'initial']);

    $blocked->assertStatus(429)->assertHeader('Retry-After', '900');

    $reservations = IsolatedGuestVerification::rows('guest_otp_request_reservations')->get();
    $expectedIpKey = hash_hmac('sha256', 'ip|203.0.113.99', Crypt::getKey());

    expect($reservations)->toHaveCount(30);
    expect($reservations->pluck('ip_key')->unique()->values()->all())->toBe([$expectedIpKey]);
});

test('D14 Owner and Member projections exclude legacy profile fields and isolate management internals', function () {
    [$owner, $wedding] = guestRsvpContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    $guest = Guest::factory()->verified()->for($wedding)->create(['email' => 'private@example.test', 'notes' => 'Internal notes', 'relationship' => 'Private relationship', 'removal_reason_code' => 'NOT_RECOGNIZED']);
    Rsvp::factory()->for($guest)->create();
    GuestMessageDelivery::factory()->for($guest)->create(['moderation_version' => 0, 'state' => 'pending']);

    $ownerData = app(GuestReadData::class)->handle($owner, $wedding, $guest);
    $memberData = app(GuestReadData::class)->handle($member, $wedding, $guest);

    expect($ownerData['phone'])->toBe('+6281234567890');
    expect($ownerData['moderation_reason'])->toBe('NOT_RECOGNIZED');
    expect($ownerData['delivery_status'])->toBe('pending');
    expect($memberData['phone'])->not->toBe('+6281234567890')->toContain('7890');
    expect($memberData)->not->toHaveKeys(['moderation_reason', 'delivery_status', 'email', 'relationship', 'notes', 'guest_group']);
    expect(array_keys($memberData))->toHaveCount(5)->toContain('id', 'name', 'phone', 'rsvp', 'permissions');
    expect($memberData['permissions'])->toBe(['generate_invitation' => false, 'copy_invitation' => false, 'regenerate_invitation' => false]);
    $this->actingAs($member)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'capacity' => 0, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => 15])->assertForbidden();
});

test('G03 Owner RSVP settings HTTP updates enforce integer range and preserve credential generation', function (mixed $offset, bool $valid) {
    [$owner, $wedding] = guestRsvpContext();
    $response = $this->actingAs($owner)->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => $wedding->planning_cycle_version, 'capacity' => 0, 'max_pax_per_rsvp' => 2, 'rsvp_deadline_days_before' => $offset]);

    if ($valid) {
        $response->assertOk()->assertJsonPath('state', 'saved');
        expect($wedding->fresh()->rsvp_deadline_days_before)->toBe($offset);
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors('rsvp_deadline_days_before');
        expect($wedding->fresh()->rsvp_deadline_days_before)->toBe(15);
    }
    expect($wedding->fresh()->guest_invitation_generation)->toBe(1);
})->with([[1, true], [365, true], [0, false], [366, false], [1.5, false], ['invalid', false]]);

test('L01 Owner dashboard receives non-secret invitation metadata while Member dashboard does not', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('guestInvitation.generation', 1)
        ->where('guestInvitation.state', 'active')->missing('guestInvitation.url')->missing('guestInvitation.token'));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);

    $this->actingAs($member)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->missing('guestInvitation'));
    expect(session()->getOldInput())->toBe([]);
});

test('G01 cancelled Wedding Owner viewing remains available with unavailable invitation metadata', function () {
    [$owner, $wedding] = guestRsvpContext();
    $wedding->forceFill(['status' => 'Cancelled'])->saveOrFail();

    $this->actingAs($owner)->get(route('weddings.show', $wedding))->assertInertia(fn (Assert $page) => $page->where('guestInvitation.state', 'unavailable')->where('guestInvitation.can_copy', false));
});

test('S02 invalid-code verification does not disclose whether a read-purpose phone has a Guest record', function () {
    [, $wedding, $token] = guestRsvpContext();
    Guest::factory()->verified()->for($wedding)->create();
    $this->get(route('guest-invitations.show', $token));
    $existing = $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'read']);
    $existing->assertOk();
    $wrongExistingCode = app(GuestOtpTransport::class)->sent($existing->json('challenge_id'))['code'] === '000000' ? '000001' : '000000';
    $existingError = $this->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $existing->json('challenge_id'), 'code' => $wrongExistingCode]);
    $missing = $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567891', 'purpose' => 'read']);
    $missing->assertOk();

    $wrongMissingCode = app(GuestOtpTransport::class)->sent($missing->json('challenge_id'))['code'] === '000000' ? '000001' : '000000';
    $missingError = $this->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $missing->json('challenge_id'), 'code' => $wrongMissingCode]);

    $existingError->assertUnprocessable();
    $missingError->assertUnprocessable();
    expect($missingError->json())->toBe($existingError->json());
    expect(PhoneVerificationChallenge::query()->findOrFail($existing->json('challenge_id'))->failed_attempts)->toBe(1);
    expect(PhoneVerificationChallenge::query()->findOrFail($missing->json('challenge_id'))->failed_attempts)->toBe(1);
});

test('S03 persistence failures return sanitized errors and log no exception payload or Guest authority', function () {
    [, , $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    $id = verifyGuestHttp($this);
    $event = 'eloquent.saving: '.Rsvp::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Sensitive exception payload 012345.');
    });
    Log::spy();
    try {
        $response = $this->postJson(route('guest-rsvp.store'), ['challenge_id' => $id, 'operation_id' => (string) Str::uuid(), 'name' => 'Guest', 'attendance_status' => 'hadir', 'pax_confirmed' => 1]);
        $response->assertServiceUnavailable()->assertHeader('Cache-Control', 'no-store, private');
        expect($response->getContent())->not->toContain('012345')->not->toContain($token);
        Log::shouldHaveReceived('error')->once()->with('Guest RSVP operation failed.', ['exception' => RuntimeException::class, 'route' => 'guest-rsvp.store']);
        IsolatedGuestVerification::assertCount($this, 'guests', 0);
        expect(PhoneVerificationChallenge::query()->findOrFail($id)->consumed_at)->toBeNull();
    } finally {
        app('events')->forget($event);
    }
});

test('S04 native CSRF protection rejects public mutations without a valid browser token', function () {
    [, , $token] = guestRsvpContext();
    config(['cache.default' => 'database', 'session.driver' => 'database']);
    app('session')->forgetDrivers();
    $this->get(route('guest-invitations.show', $token));
    app()->instance('env', 'local');
    try {
        $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertStatus(419)->assertHeader('Referrer-Policy', 'no-referrer');
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
    } finally {
        app()->instance('env', 'testing');
    }
});

test('D14 a Member cannot project a foreign Guest or read a cancelled Wedding', function () {
    [, $wedding] = guestRsvpContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    [, $foreign] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($foreign)->create();
    expect(fn () => app(GuestReadData::class)->handle($member, $wedding, $guest))->toThrow(ModelNotFoundException::class);
    $ownGuest = Guest::factory()->verified()->for($wedding)->create();
    $wedding->forceFill(['status' => 'Cancelled'])->saveOrFail();

    expect(fn () => app(GuestReadData::class)->handle($member, $wedding, $ownGuest))->toThrow(AuthorizationException::class);
});

test('S05 public verification refuses an unavailable transport without accepting a request reservation', function () {
    [, , $token] = guestRsvpContext();
    $this->get(route('guest-invitations.show', $token));
    config(['guest-rsvp.transport' => 'disabled']);

    $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertServiceUnavailable();
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
    IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
});

test('S05 a valid production web session cannot use a configured fake transport', function () {
    [, , $token] = guestRsvpContext();
    config(['cache.default' => 'database', 'session.driver' => 'database']);
    app('session')->forgetDrivers();
    $this->get(route('guest-invitations.show', $token));
    app(GuestOtpTransport::class);
    $this->withCookie(config('session.cookie'), session()->getId())->withHeader('X-CSRF-TOKEN', session()->token());
    app()->instance('env', 'production');
    try {
        $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'initial'])->assertServiceUnavailable();
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
        IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
    } finally {
        app()->instance('env', 'testing');
    }
});

test('D04 public fresh OTP reconfirmation uses own scoped session and never leaks grant before verification', function () {
    IsolatedGuestVerification::open();
    [$owner,$wedding,$token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $rsvp = Rsvp::factory()->for($guest)->create(['change_count' => 1]);
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'restore');
    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show'));
    $this->get(route('guest-rsvp.show'))->assertInertia(fn (Assert $page) => $page->missing('invitation.reconfirmation_expires_at')->missing('invitation.guests'));
    $id = verifyGuestHttp($this, purpose: 'reconfirm');
    $this->getJson(route('guest-rsvp.own'))->assertOk()->assertJsonPath('state', 'pending_reconfirmation')->assertJsonPath('can_reconfirm', true)->assertJsonMissingPath('moderation_version');
    $input = ['challenge_id' => $id, 'operation_id' => (string) Str::uuid(), 'attendance_status' => 'hadir', 'pax_confirmed' => 2];
    $this->post(route('guest-rsvp.reconfirm'), $input)->assertRedirect(route('guest-rsvp.show'))->assertSessionHasNoErrors();
    expect($guest->fresh()->requires_reconfirmation)->toBeFalse()->and($rsvp->fresh()->change_count)->toBe(1);
    $this->post(route('guest-rsvp.reconfirm'), $input)->assertRedirect(route('guest-rsvp.show'))->assertSessionHasNoErrors();
});

test('reconfirmation OTP issuance does not reveal pending or unknown identity before verification', function () {
    IsolatedGuestVerification::open();
    [$owner,$wedding,$token] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'remove', 'ADMIN_CORRECTION');
    app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'restore');
    $this->get(route('guest-invitations.show', $token));
    $known = $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567890', 'purpose' => 'reconfirm'])->assertOk();
    $unknown = $this->postJson(route('guest-phone-challenges.store'), ['phone_number' => '081234567891', 'purpose' => 'reconfirm'])->assertOk();
    expect(array_keys($known->json()))->toBe(array_keys($unknown->json()));
    $unknownId = $unknown->json('challenge_id');
    $code = app(GuestOtpTransport::class)->sent($unknownId)['code'];
    $this->postJson(route('guest-phone-challenges.verify'), ['challenge_id' => $unknownId, 'code' => $code])->assertUnprocessable();
    expect(PhoneVerificationChallenge::findOrFail($unknownId)->verified_at)->toBeNull()->and($guest->fresh()->requires_reconfirmation)->toBeTrue();
});
