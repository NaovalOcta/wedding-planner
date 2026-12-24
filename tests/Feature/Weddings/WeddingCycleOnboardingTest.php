<?php

use App\Actions\Guests\AuthorizeGuestOwner;
use App\Actions\Guests\GuestRsvpEligibility;
use App\Actions\Guests\ManageGuestInvitation;
use App\Actions\Guests\PreserveGuestInvitationExpiry;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../../Fixtures/IsolatedGuestVerification.php';

function onboardingPayload(array $overrides = []): array
{
    return array_merge([
        'wedding_name' => 'Reset Wedding',
        'bride_name' => 'New Bride',
        'groom_name' => 'New Groom',
        'wedding_date' => '2030-04-05',
        'wedding_end_date' => '2030-04-06',
        'venue' => 'New Venue',
        'address' => 'New Address',
        'city' => 'Jakarta',
        'expected_cycle' => '1',
    ], $overrides);
}

function onboardingHousehold(string $key, array $weddingOverrides = []): array
{
    $owner = User::factory()->create(['name' => "Onboarding Owner {$key}"]);
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(array_merge([
        'wedding_name' => "Original {$key}",
        'bride_name' => 'Original Bride',
        'groom_name' => 'Original Groom',
        'wedding_date' => '2030-01-01',
        'wedding_end_date' => '2030-01-02',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
        'initial_guest_count' => 150,
        'rsvp_capacity_enabled' => true,
        'rsvp_capacity' => 20,
        'rsvp_max_pax' => 3,
        'rsvp_deadline_days_before' => 30,
        'description' => 'Original description',
        'venue' => 'Original Venue',
        'address' => 'Original Address',
        'city' => 'Jakarta',
    ], $weddingOverrides));
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    return [$owner, $wedding, $member];
}

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

test('re-onboarding initializes a fresh cycle on the same root with Information allowlist only', function () {
    [$owner, $wedding] = onboardingHousehold('same-root');
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $response = $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload([
        'wedding_date' => '2030-04-05',
        'wedding_end_date' => '2030-04-06',
        'expected_cycle' => '2',
        'initial_guest_count' => 250,
        'description' => null,
    ]));

    $response->assertRedirect(route('weddings.show', $wedding));
    $fresh = $wedding->fresh();
    expect($fresh->id)->toBe($wedding->id)
        ->and($fresh->wedding_name)->toBe('Reset Wedding')
        ->and($fresh->description)->toBeNull()
        ->and($fresh->initial_guest_count)->toBe(250)
        ->and($fresh->rsvp_capacity_enabled)->toBeTrue()
        ->and($fresh->rsvp_capacity)->toBe(250)
        ->and($fresh->rsvp_max_pax)->toBe(2)
        ->and($fresh->rsvp_deadline_days_before)->toBe(15)
        ->and($fresh->onboarding_status)->toBe('completed')
        ->and($fresh->status)->toBe('Planning')
        ->and($fresh->planning_cycle_version)->toBe('2');
    expect(Guest::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
});

test('all ten Information fields round-trip exactly through re-onboarding', function () {
    [$owner, $wedding] = onboardingHousehold('roundtrip');
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload([
        'wedding_name' => 'Roundtrip Name',
        'bride_name' => 'Roundtrip Bride',
        'groom_name' => 'Roundtrip Groom',
        'wedding_date' => '2030-05-01',
        'wedding_end_date' => '2030-05-03',
        'description' => 'A careful description',
        'initial_guest_count' => 0,
        'venue' => 'Roundtrip Venue',
        'address' => 'Roundtrip Address 1',
        'city' => 'Yogyakarta',
        'expected_cycle' => '2',
    ]))->assertRedirect();

    $fresh = $wedding->fresh();
    expect($fresh->wedding_name)->toBe('Roundtrip Name')
        ->and($fresh->bride_name)->toBe('Roundtrip Bride')
        ->and($fresh->groom_name)->toBe('Roundtrip Groom')
        ->and($fresh->wedding_date->format('Y-m-d'))->toBe('2030-05-01')
        ->and($fresh->wedding_end_date->format('Y-m-d'))->toBe('2030-05-03')
        ->and($fresh->description)->toBe('A careful description')
        ->and($fresh->initial_guest_count)->toBe(0)
        ->and($fresh->rsvp_capacity_enabled)->toBeFalse()
        ->and($fresh->rsvp_capacity)->toBeNull()
        ->and($fresh->venue)->toBe('Roundtrip Venue')
        ->and($fresh->address)->toBe('Roundtrip Address 1')
        ->and($fresh->city)->toBe('Yogyakarta');
});

test('a zero or null estimate initializes an unbounded capacity; a positive estimate binds the capacity', function (int|string|null $estimate, bool $enabled, ?int $capacity) {
    [$owner, $wedding] = onboardingHousehold('capacity'.(string) $estimate);
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload([
        'expected_cycle' => '2',
        'initial_guest_count' => $estimate === '' ? null : $estimate,
    ]))->assertRedirect();

    expect($wedding->fresh()->rsvp_capacity_enabled)->toBe($enabled)
        ->and($wedding->fresh()->rsvp_capacity)->toBe($capacity);
})->with([
    'positive estimate' => [80, true, 80],
    'zero estimate' => [0, false, null],
    'null estimate' => [null, false, null],
]);

test('creation initializes the same capacity semantics from the initial estimate', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)->post(route('weddings.store'), guestWeddingDates('2030-11-30', '2030-11-30', ['initial_guest_count' => 120]))
        ->assertRedirect();
    $wedding = Wedding::query()->sole();
    expect($wedding->rsvp_capacity_enabled)->toBeTrue()
        ->and($wedding->rsvp_capacity)->toBe(120)
        ->and($wedding->rsvp_max_pax)->toBe(2)
        ->and($wedding->rsvp_deadline_days_before)->toBe(15)
        ->and($wedding->planning_cycle_version)->toBe('1');
});

test('completion rejects a stale expected cycle without mutating the wedding', function () {
    [$owner, $wedding] = onboardingHousehold('stale');
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '1']))
        ->assertStatus(409);

    $fresh = $wedding->fresh();
    expect($fresh->onboarding_status)->toBe('incomplete')
        ->and($fresh->wedding_name)->toBe('Original stale')
        ->and($fresh->planning_cycle_version)->toBe('2');
});

test('completion rejects member and outsider actors without revealing state', function (string $scenario) {
    [$owner, $wedding, $member] = onboardingHousehold('deny'.$scenario);
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $actor = match ($scenario) {
        'member' => $member,
        'outsider' => User::factory()->create(),
        default => throw new LogicException('Unknown scenario'),
    };

    $this->actingAs($actor)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2']))
        ->assertForbidden();

    expect($wedding->fresh()->onboarding_status)->toBe('incomplete');
})->with(['member', 'outsider']);

test('a completed wedding rejects a second completion with the previous epoch and leaves new-cycle data intact', function () {
    [$owner, $wedding] = onboardingHousehold('replay');
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2', 'initial_guest_count' => 300]))->assertRedirect();
    $freshGuest = Guest::factory()->verified('+62813000555')->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '1', 'initial_guest_count' => 999]))
        ->assertStatus(409);
    expect($wedding->fresh()->initial_guest_count)->toBe(300);
    expect(Guest::query()->find($freshGuest->id))->not->toBeNull();
});

test('a second completion of the same epoch is a validation error and does not duplicate onboarding', function () {
    [$owner, $wedding] = onboardingHousehold('repeat');
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2']))->assertRedirect();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2']))
        ->assertSessionHasErrors('wedding');
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
});

test('client supplied lifecycle and credentials are ignored; the cycle restarts from approved defaults', function () {
    [$owner, $wedding] = onboardingHousehold('crafted');
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload([
        'expected_cycle' => '2',
        'initial_guest_count' => 10,
        'status' => 'Cancelled',
        'onboarding_status' => 'incomplete',
        'planning_cycle_version' => '77',
        'guest_invitation_generation' => 99,
        'rsvp_max_pax' => 5,
        'rsvp_capacity_enabled' => false,
        'rsvp_capacity' => 999,
        'rsvp_deadline_days_before' => 1,
    ]))->assertRedirect();

    $fresh = $wedding->fresh();
    expect($fresh->status)->toBe('Planning')
        ->and($fresh->onboarding_status)->toBe('completed')
        ->and($fresh->planning_cycle_version)->toBe('2')
        ->and($fresh->guest_invitation_generation)->not->toBe(99)
        ->and($fresh->rsvp_max_pax)->toBe(2)
        ->and($fresh->rsvp_capacity_enabled)->toBeTrue()
        ->and($fresh->rsvp_capacity)->toBe(10)
        ->and($fresh->rsvp_deadline_days_before)->toBe(15);
});

test('the re-onboarding completion provisions a fresh Invitation Link for the new cycle only', function () {
    [$owner, $wedding, $token] = array_values((function () {
        [$owner, $wedding] = onboardingHousehold('provision');
        $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);

        return ['owner' => $owner, 'wedding' => $wedding, 'token' => $credential['token']];
    })());
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    expect($wedding->fresh()->guest_invitation_token_hash)->toBeNull();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2']))
        ->assertRedirect();

    $fresh = $wedding->fresh();
    $generation = (int) $fresh->guest_invitation_generation;
    expect($fresh->guest_invitation_token_hash)->not->toBeNull()
        ->and($generation)->toBeGreaterThan(1) // rotated by the reset, then provisioned fresh
        ->and($fresh->guest_invitation_expires_at)->not->toBeNull();

    // The fresh link works; the previous one never does.
    $this->get(route('guest-invitations.show', $token))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $newToken = app(ManageGuestInvitation::class)->handle($owner, $wedding->fresh(), 'copy', $generation)['token'];
    expect($newToken)->not->toBe($token);
    $this->get(route('guest-invitations.show', $newToken))->assertRedirect(route('guest-rsvp.show', absolute: false));
});

test('a provisioning failure leaves the committed completion intact and recovery provisions through generate', function () {
    [$owner, $wedding] = onboardingHousehold('provision-fail');
    app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    // Force the post-commit provision hook to fail; the completion itself must survive.
    $this->app->instance(ManageGuestInvitation::class, new class(app(AuthorizeGuestOwner::class), app(GuestRsvpEligibility::class), app(PreserveGuestInvitationExpiry::class)) extends ManageGuestInvitation
    {
        public function provision(User $actor, Wedding $parent): array
        {
            throw new RuntimeException('provisioning down');
        }
    });

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2']))
        ->assertRedirect(route('weddings.show', $wedding));

    expect($wedding->fresh()->onboarding_status)->toBe('completed');
    expect($wedding->fresh()->guest_invitation_token_hash)->toBeNull();

    // Recovery: forget the sabotaged binding so the real service auto-resolves, then explicit owner recovery provisions the missing credential.
    $this->app->forgetInstance(ManageGuestInvitation::class);
    $generation = (int) $wedding->fresh()->guest_invitation_generation;
    $response = $this->actingAs($owner)->postJson(route('weddings.guest-invitation.regenerate', $wedding), ['expected_generation' => $generation]);
    $response->assertOk()->assertJsonStructure(['url', 'generation']);
    expect($wedding->fresh()->guest_invitation_token_hash)->not->toBeNull();
});

test('the scheduler does not reopen an incomplete wedding', function () {
    [$owner, $wedding] = onboardingHousehold('scheduler', ['wedding_date' => '2020-01-01', 'wedding_end_date' => '2020-01-02', 'status' => 'Completed']);
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $updated = app(SyncWeddingLifecycle::class)->handle(now('UTC'));

    expect($updated)->toBe(0);
    expect($wedding->fresh()->onboarding_status)->toBe('incomplete');
    expect($wedding->fresh()->status)->toBe('Completed');
});

test('the owner re-onboarding flow works end to end over HTTP with the previous invitation dead', function () {
    [$owner, $wedding] = onboardingHousehold('e2e');
    $credential = app(ManageGuestInvitation::class)->handle($owner, $wedding, 'generate', 0);
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $page = $this->actingAs($owner)->get(route('weddings.onboarding.edit', $wedding))->assertOk();
    $page->assertInertia(fn (Assert $props) => $props->component('weddings/onboarding')
        ->where('weddingId', (string) $wedding->id)
        ->where('expectedCycle', '2')
        ->where('onboardingInput.wedding_name', 'Original e2e')
        ->where('onboardingInput.initial_guest_count', 150)
        ->where('onboardingInput.description', 'Original description'));

    $this->post(route('weddings.onboarding.complete', $wedding), onboardingPayload(['expected_cycle' => '2', 'initial_guest_count' => 40]))->assertRedirect();

    $this->get(route('weddings.show', $wedding))->assertOk();
    $newToken = app(ManageGuestInvitation::class)->handle($owner, $wedding->fresh(), 'copy', (int) $wedding->fresh()->guest_invitation_generation)['token'];
    $this->get(route('guest-invitations.show', $newToken))->assertRedirect(route('guest-rsvp.show', absolute: false));
    $this->get(route('guest-invitations.show', $credential['token']))->assertRedirect(route('guest-rsvp.show', absolute: false));
});
