<?php

use App\Actions\Weddings\BuildWeddingDashboardData;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Checklist;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Guest;
use App\Models\RecurrenceGroup;
use App\Models\Rsvp;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Database\Seeders\GuestRsvpDashboardPendingReconfirmationSeeder;
use Database\Seeders\GuestRsvpDashboardTestingSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * @return array{owner: User, wedding: Wedding, decoyOwner: User, decoyWedding: Wedding}
 */
function createGuestRsvpSeederFixture(): array
{
    $weddingDate = CarbonImmutable::now('Asia/Jakarta')->addMonths(4)->toDateString();
    $decoyOwner = User::factory()->create(['email' => 'dashboard-seeder-decoy@example.test']);
    $decoyWedding = Wedding::factory()->create([
        'id' => 1,
        'wedding_date' => $weddingDate,
        'wedding_end_date' => $weddingDate,
        'status' => 'Planning',
        'onboarding_status' => 'completed',
    ]);
    WeddingMember::factory()->owner()->for($decoyOwner)->for($decoyWedding)->create();

    $owner = User::factory()->create(['email' => 'dashboard-seeder-target@example.test']);
    $wedding = Wedding::factory()->create([
        'wedding_date' => $weddingDate,
        'wedding_end_date' => $weddingDate,
        'status' => 'Planning',
        'onboarding_status' => 'completed',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $category = BudgetCategory::factory()->custom($decoyWedding)->create();
    $budget = Budget::factory()->for($decoyWedding)->create(['budget_category_id' => $category->getKey()]);
    $checklist = Checklist::factory()->for($decoyWedding)->create();
    $recurrenceGroup = RecurrenceGroup::factory()->for($decoyWedding)->create();
    $guest = Guest::factory()->for($decoyWedding)->verified('+6281234567099')->create([
        'guest_group' => 'Unrelated dashboard seeder Guest',
    ]);

    Rsvp::factory()->for($guest)->create();
    Expense::factory()->for($budget)->create();
    Task::factory()->grouped($checklist)->create();
    Event::factory()->scheduled()->for($decoyWedding)->create();
    Appointment::factory()->inGroup($recurrenceGroup, 1)->create();
    WeddingVendor::factory()->for($decoyWedding)->create(['budget_category_id' => $category->getKey()]);

    return ['owner' => $owner, 'wedding' => $wedding, 'decoyOwner' => $decoyOwner, 'decoyWedding' => $decoyWedding];
}

/**
 * @return array<string, array{guest_id: string, rsvp_id: ?string}>
 */
function guestRsvpSeederIdentityMap(Wedding $wedding): array
{
    return Guest::query()
        ->where('wedding_id', $wedding->getKey())
        ->orderBy('guest_group')
        ->with('rsvp')
        ->get()
        ->mapWithKeys(fn (Guest $guest): array => [(string) $guest->guest_group => [
            'guest_id' => (string) $guest->getKey(),
            'rsvp_id' => $guest->rsvp === null ? null : (string) $guest->rsvp->getKey(),
        ]])
        ->all();
}

/** @return array<string, mixed> */
function guestRsvpSeederRawGuestSnapshot(Guest $guest): array
{
    $snapshot = $guest->getRawOriginal();
    ksort($snapshot);

    return $snapshot;
}

/**
 * @return list<string>
 */
function guestRsvpSeederExpectedMarkers(): array
{
    return [
        'DASHBOARD-TEST|BASELINE|ATTENDING|01',
        'DASHBOARD-TEST|BASELINE|ATTENDING|02',
        'DASHBOARD-TEST|BASELINE|ATTENDING|03',
        'DASHBOARD-TEST|BASELINE|ATTENDING|04',
        'DASHBOARD-TEST|BASELINE|DECLINING|01',
        'DASHBOARD-TEST|BASELINE|DECLINING|02',
        'DASHBOARD-TEST|SCENARIO|REMOVED-EXCLUDED',
        'DASHBOARD-TEST|SCENARIO|PENDING-RECONFIRMATION',
    ];
}

/**
 * @return array<string, mixed>
 */
function guestRsvpSeederProtectedState(Wedding $targetWedding): array
{
    $unrelatedGuestIds = Guest::query()
        ->where('wedding_id', '!=', $targetWedding->getKey())
        ->orderBy('id')
        ->pluck('id');
    $tables = [
        'users', 'weddings', 'wedding_members', 'budget_categories', 'budgets', 'expenses',
        'checklists', 'tasks', 'events', 'recurrence_groups', 'appointments', 'wedding_vendors',
        'phone_verification_challenges', 'guest_message_deliveries',
    ];
    $state = [];

    foreach ($tables as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->map(
            fn (object $row): array => get_object_vars($row),
        )->all();
    }

    $state['unrelated_guests'] = Guest::query()
        ->where('wedding_id', '!=', $targetWedding->getKey())
        ->orderBy('id')
        ->get()
        ->map(fn (Guest $guest): array => $guest->getAttributes())
        ->all();
    $state['unrelated_rsvps'] = Rsvp::query()
        ->whereIn('guest_id', $unrelatedGuestIds)
        ->orderBy('id')
        ->get()
        ->map(fn (Rsvp $rsvp): array => $rsvp->getAttributes())
        ->all();

    return $state;
}

/** @param array<string, bool|int> $expected */
function expectGuestRsvpDashboardMetrics(User $owner, Wedding $wedding, array $expected): void
{
    $summary = app(BuildWeddingDashboardData::class)
        ->handle($owner, $wedding, CarbonImmutable::now('UTC'))['guests'];

    expect($summary['state'])->toBe('ready')
        ->and($summary['data'])->toBe($expected);
}

function fakeGuestRsvpSeederSideEffects(): void
{
    Bus::fake();
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
}

function expectNoGuestRsvpSeederSideEffects(): void
{
    Bus::assertNothingDispatched();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
}

test('Guest and RSVP dashboard testing seeder accepts the approved testing host port', function (): void {
    ['owner' => $owner, 'wedding' => $wedding] = createGuestRsvpSeederFixture();
    config(['database.connections.mysql.port' => 3327]);

    expect((new GuestRsvpDashboardTestingSeeder)->runForTesting($owner, $wedding)['scenario'])->toBe('baseline');
});

test('Guest and RSVP dashboard seeder rejects unapproved host ports', function (string $environment, int $port): void {
    ['owner' => $owner, 'wedding' => $wedding] = createGuestRsvpSeederFixture();
    $originalEnvironment = app()->environment();
    app()->instance('env', $environment);
    config([
        'database.connections.mysql.database' => $environment === 'local' ? 'wedding-planner' : 'wedding_planner_testing',
        'database.connections.mysql.port' => $port,
    ]);

    try {
        $seeder = new GuestRsvpDashboardTestingSeeder;
        expect(fn () => $environment === 'local' ? $seeder->run() : $seeder->runForTesting($owner, $wedding))
            ->toThrow(LogicException::class, 'allowlisted');
    } finally {
        app()->instance('env', $originalEnvironment);
    }
})->with([['testing', 3317], ['testing', 3318], ['testing', 3306], ['local', 3317], ['local', 3327]]);

test('Guest and RSVP dashboard seeders preserve synthetic identities across the four independent fixture states', function (): void {
    ['owner' => $owner, 'wedding' => $wedding] = createGuestRsvpSeederFixture();
    expect((int) $wedding->getKey())->toBeGreaterThan(1)
        ->and((int) $wedding->getKey())->toBeLessThanOrEqual(9_007_199_254_740_991);
    $protectedState = guestRsvpSeederProtectedState($wedding);
    fakeGuestRsvpSeederSideEffects();

    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->run())
        ->toThrow(LogicException::class, 'explicit synthetic target');

    $baselineExpected = [
        'totalGroups' => 6,
        'attendingGroups' => 4,
        'decliningGroups' => 2,
        'pendingGroups' => 0,
        'attendingPeople' => 10,
        'confirmationPercent' => 67,
        'requiresReview' => false,
    ];
    $pendingExpected = [
        'totalGroups' => 7,
        'attendingGroups' => 4,
        'decliningGroups' => 2,
        'pendingGroups' => 1,
        'attendingPeople' => 10,
        'confirmationPercent' => 57,
        'requiresReview' => false,
    ];

    $baseline = (new GuestRsvpDashboardTestingSeeder)->runForTesting($owner, $wedding);
    expect($baseline['scenario'])->toBe('baseline')
        ->and($baseline['metrics'])->toBe($baselineExpected)
        ->and($baseline['seed_guest_rows'])->toBe(8)
        ->and($baseline['seed_rsvp_rows'])->toBe(8);
    expectGuestRsvpDashboardMetrics($owner, $wedding, $baselineExpected);

    $expectedMarkers = guestRsvpSeederExpectedMarkers();
    $baselineIdentityMap = guestRsvpSeederIdentityMap($wedding);
    $baselineMarkers = array_keys($baselineIdentityMap);
    sort($expectedMarkers);
    sort($baselineMarkers);
    expect($baselineMarkers)->toBe($expectedMarkers)
        ->and(count(array_unique(array_column($baselineIdentityMap, 'guest_id'))))->toBe(8)
        ->and(count(array_unique(array_column($baselineIdentityMap, 'rsvp_id'))))->toBe(8);

    $removedGuest = Guest::query()->where('wedding_id', $wedding->getKey())
        ->where('guest_group', 'DASHBOARD-TEST|SCENARIO|REMOVED-EXCLUDED')->firstOrFail();
    $removedRsvp = Rsvp::query()->where('guest_id', $removedGuest->getKey())->firstOrFail();
    $pendingGuest = Guest::query()->where('wedding_id', $wedding->getKey())
        ->where('guest_group', GuestRsvpDashboardTestingSeeder::PENDING_RECONFIRMATION_MARKER)->firstOrFail();
    $pendingRsvp = Rsvp::query()->where('guest_id', $pendingGuest->getKey())->firstOrFail();
    expect($removedGuest->removed_at)->not->toBeNull()
        ->and($removedRsvp->attendance_status)->toBe('hadir')
        ->and($removedRsvp->pax_confirmed)->toBe(5)
        ->and($pendingGuest->removed_at)->not->toBeNull()
        ->and($pendingRsvp->attendance_status)->toBe('hadir')
        ->and($pendingRsvp->pax_confirmed)->toBe(3)
        ->and(guestRsvpSeederProtectedState($wedding))->toBe($protectedState);

    $pending = (new GuestRsvpDashboardPendingReconfirmationSeeder)
        ->runForTesting($owner, $wedding, 'pending-reconfirmation');
    $pendingGuest->refresh();
    expect($pending['scenario'])->toBe('pending-reconfirmation')
        ->and($pending['metrics'])->toBe($pendingExpected)
        ->and($pending['seed_guest_rows'])->toBe(8)
        ->and($pending['seed_rsvp_rows'])->toBe(8)
        ->and($pendingGuest->removed_at)->toBeNull()
        ->and($pendingGuest->requires_reconfirmation)->toBeTrue()
        ->and($pendingGuest->reconfirmation_reserved_pax)->toBe(3)
        ->and($pendingGuest->reconfirmation_consumed_at)->toBeNull()
        ->and($pendingRsvp->fresh()->attendance_status)->toBe('hadir')
        ->and($pendingRsvp->fresh()->pax_confirmed)->toBe(3)
        ->and(guestRsvpSeederIdentityMap($wedding))->toBe($baselineIdentityMap);
    expectGuestRsvpDashboardMetrics($owner, $wedding, $pendingExpected);
    expect(guestRsvpSeederProtectedState($wedding))->toBe($protectedState);

    $pendingIdentity = guestRsvpSeederRawGuestSnapshot($pendingGuest);
    $pendingRepeat = (new GuestRsvpDashboardPendingReconfirmationSeeder)
        ->runForTesting($owner, $wedding, 'pending-reconfirmation');
    $pendingGuest->refresh();
    expect($pendingRepeat['scenario'])->toBe('pending-reconfirmation')
        ->and(guestRsvpSeederRawGuestSnapshot($pendingGuest))->toBe($pendingIdentity)
        ->and(guestRsvpSeederIdentityMap($wedding))->toBe($baselineIdentityMap);
    expectGuestRsvpDashboardMetrics($owner, $wedding, $pendingExpected);
    expect(guestRsvpSeederProtectedState($wedding))->toBe($protectedState);

    $restoredBaseline = (new GuestRsvpDashboardTestingSeeder)->runForTesting($owner, $wedding);
    $pendingGuest->refresh();
    expect($restoredBaseline['scenario'])->toBe('baseline')
        ->and($restoredBaseline['metrics'])->toBe($baselineExpected)
        ->and($pendingGuest->removed_at)->not->toBeNull()
        ->and($pendingRsvp->fresh()->attendance_status)->toBe('hadir')
        ->and($pendingRsvp->fresh()->pax_confirmed)->toBe(3)
        ->and(guestRsvpSeederIdentityMap($wedding))->toBe($baselineIdentityMap);
    expectGuestRsvpDashboardMetrics($owner, $wedding, $baselineExpected);
    expect(guestRsvpSeederProtectedState($wedding))->toBe($protectedState);
    expectNoGuestRsvpSeederSideEffects();
});

test('Guest and RSVP dashboard seeder refuses an existing active Guest that would change the totals', function (): void {
    ['owner' => $owner, 'wedding' => $wedding] = createGuestRsvpSeederFixture();
    $unmanagedGuest = Guest::factory()->for($wedding)->verified('+6281234567088')->create([
        'guest_group' => 'Existing synthetic Guest group',
    ]);
    $guestSnapshot = guestRsvpSeederRawGuestSnapshot($unmanagedGuest->fresh());
    $protectedState = guestRsvpSeederProtectedState($wedding);
    fakeGuestRsvpSeederSideEffects();

    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($owner, $wedding))
        ->toThrow(RuntimeException::class, 'Existing non-removed Guest records');

    expect(Guest::query()->where('wedding_id', $wedding->getKey())->count())->toBe(1)
        ->and(Rsvp::query()->where('guest_id', $unmanagedGuest->getKey())->count())->toBe(0)
        ->and(guestRsvpSeederRawGuestSnapshot($unmanagedGuest->fresh()))->toBe($guestSnapshot)
        ->and(guestRsvpSeederProtectedState($wedding))->toBe($protectedState);
    expectNoGuestRsvpSeederSideEffects();
});

test('Guest and RSVP dashboard testing seeder rejects a non-synthetic Owner target without changing data', function (): void {
    $fixture = createGuestRsvpSeederFixture();
    $invalidOwner = User::factory()->create(['email' => 'dashboard-seeder-owner@invalid.example']);
    WeddingMember::factory()->owner()->for($invalidOwner)->for($fixture['wedding'])->create();
    $unverifiedOwner = User::factory()->create([
        'email' => 'dashboard-seeder-unverified@example.test',
        'email_verified_at' => null,
    ]);
    WeddingMember::factory()->owner()->for($unverifiedOwner)->for($fixture['wedding'])->create();
    $protectedState = guestRsvpSeederProtectedState($fixture['wedding']);
    fakeGuestRsvpSeederSideEffects();

    $missingWedding = Wedding::factory()->make();
    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($fixture['owner'], $missingWedding))
        ->toThrow(RuntimeException::class, 'already be persisted');
    expect(guestRsvpSeederProtectedState($fixture['wedding']))->toBe($protectedState);

    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($fixture['decoyOwner'], $fixture['decoyWedding']))
        ->toThrow(RuntimeException::class, 'safe ID greater than 1');
    expect(guestRsvpSeederProtectedState($fixture['wedding']))->toBe($protectedState);

    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($fixture['owner'], $fixture['decoyWedding']))
        ->toThrow(RuntimeException::class, 'must belong to the synthetic Owner');
    expect(guestRsvpSeederProtectedState($fixture['wedding']))->toBe($protectedState);

    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($invalidOwner, $fixture['wedding']))
        ->toThrow(RuntimeException::class, 'synthetic account');
    expect(fn () => (new GuestRsvpDashboardTestingSeeder)->runForTesting($unverifiedOwner, $fixture['wedding']))
        ->toThrow(RuntimeException::class, 'synthetic account');

    expect(Guest::query()->where('wedding_id', $fixture['wedding']->getKey())->count())->toBe(0)
        ->and(Rsvp::query()->count())->toBe(1)
        ->and(guestRsvpSeederProtectedState($fixture['wedding']))->toBe($protectedState);
    expectNoGuestRsvpSeederSideEffects();
});
