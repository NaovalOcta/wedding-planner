<?php

namespace Database\Seeders;

use App\Actions\Guests\GuestReconfirmationGrant;
use App\Actions\Guests\GuestRsvpEligibility;
use App\Actions\Guests\ManageGuestModeration;
use App\Actions\Guests\NormalizeIndonesianPhone;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class GuestRsvpDashboardTestingSeeder extends Seeder
{
    use WithoutModelEvents;

    public const TARGET_OWNER_EMAIL = 'nopal.r.octa@gmail.com';

    public const PENDING_RECONFIRMATION_MARKER = 'DASHBOARD-TEST|SCENARIO|PENDING-RECONFIRMATION';

    private const LOCAL_DATABASE = 'wedding-planner';

    private const TEST_DATABASE = 'wedding_planner_testing';

    /**
     * @var list<string>
     */
    private const SEED_GUEST_MARKERS = [
        'DASHBOARD-TEST|BASELINE|ATTENDING|01',
        'DASHBOARD-TEST|BASELINE|ATTENDING|02',
        'DASHBOARD-TEST|BASELINE|ATTENDING|03',
        'DASHBOARD-TEST|BASELINE|ATTENDING|04',
        'DASHBOARD-TEST|BASELINE|DECLINING|01',
        'DASHBOARD-TEST|BASELINE|DECLINING|02',
        'DASHBOARD-TEST|SCENARIO|REMOVED-EXCLUDED',
        self::PENDING_RECONFIRMATION_MARKER,
    ];

    /**
     * Seed the baseline dataset for the verified existing Owner and Wedding.
     */
    public function run(): void
    {
        $this->assertLocalCommandMode();
        $this->seedScenario('baseline');
    }

    /**
     * Run a scenario against an explicit synthetic Owner and Wedding in the isolated test database.
     *
     * @param  'baseline'|'pending-reconfirmation'  $scenario
     * @return array<string, mixed>
     */
    public function runForTesting(User $owner, Wedding $wedding, string $scenario = 'baseline'): array
    {
        if (! app()->environment('testing')) {
            throw new LogicException('The explicit Guest & RSVP testing target is available only in the testing environment.');
        }

        return ($this->withoutModelEvents(
            fn (): array => $this->seedScenario($scenario, $owner, $wedding),
        ))();
    }

    /**
     * @param  'baseline'|'pending-reconfirmation'  $scenario
     * @return array<string, mixed>
     */
    protected function seedScenario(string $scenario, ?User $targetOwner = null, ?Wedding $targetWedding = null): array
    {
        if (! in_array($scenario, ['baseline', 'pending-reconfirmation'], true)) {
            throw new LogicException('The requested Guest & RSVP testing scenario is unsupported.');
        }

        if (($targetOwner === null) !== ($targetWedding === null)) {
            throw new LogicException('An explicit testing target requires both an Owner and a Wedding.');
        }

        $databaseName = $this->assertSafeDatabase();

        $result = DB::transaction(function () use ($scenario, $targetOwner, $targetWedding): array {
            if ($targetOwner === null || $targetWedding === null) {
                if (! app()->environment('local')) {
                    throw new LogicException('Testing runs must provide an explicit synthetic Owner and Wedding.');
                }

                $owner = $this->resolveOwner();
                $wedding = $this->resolveWedding($owner);
            } else {
                [$owner, $wedding] = $this->resolveTestingTarget($targetOwner, $targetWedding);
            }

            $this->assertNoUnmanagedActiveGuests($wedding);
            $this->seedBaselineGuests($wedding);

            $pending = $this->ensurePendingScenarioGuest($wedding);

            if ($scenario === 'pending-reconfirmation') {
                $pending = $this->activatePendingScenario($owner, $wedding, $pending);
                $expected = [
                    'totalGroups' => 7,
                    'attendingGroups' => 4,
                    'decliningGroups' => 2,
                    'pendingGroups' => 1,
                    'attendingPeople' => 10,
                    'confirmationPercent' => 57,
                    'requiresReview' => false,
                ];
            } else {
                $this->keepPendingScenarioRemoved($wedding, $pending);
                $expected = [
                    'totalGroups' => 6,
                    'attendingGroups' => 4,
                    'decliningGroups' => 2,
                    'pendingGroups' => 0,
                    'attendingPeople' => 10,
                    'confirmationPercent' => 67,
                    'requiresReview' => false,
                ];
            }

            $this->assertSeedRecordCounts($wedding);

            return [
                'wedding_id' => (string) $wedding->getKey(),
                'wedding_name' => $wedding->wedding_name,
                'scenario' => $scenario,
                'metrics' => $this->verifiedFixtureMetrics($wedding, $expected),
                'seed_guest_rows' => Guest::query()
                    ->where('wedding_id', $wedding->getKey())
                    ->whereIn('guest_group', self::SEED_GUEST_MARKERS)
                    ->count(),
                'seed_rsvp_rows' => Rsvp::query()
                    ->whereIn('guest_id', Guest::query()
                        ->select('id')
                        ->where('wedding_id', $wedding->getKey())
                        ->whereIn('guest_group', self::SEED_GUEST_MARKERS))
                    ->count(),
            ];
        }, 3);

        $this->command?->info("Verified {$result['scenario']} Guest & RSVP dashboard data in [{$databaseName}].");
        $this->command?->line(sprintf(
            'Owner %s, Wedding %s [%s]: %d counted groups, %d attending, %d not attending, %d pending, %d confirmed pax, %d%% confirmation; %d seeded Guests and %d seeded RSVPs.',
            self::TARGET_OWNER_EMAIL,
            $result['wedding_id'],
            $result['wedding_name'],
            $result['metrics']['totalGroups'],
            $result['metrics']['attendingGroups'],
            $result['metrics']['decliningGroups'],
            $result['metrics']['pendingGroups'],
            $result['metrics']['attendingPeople'],
            $result['metrics']['confirmationPercent'],
            $result['seed_guest_rows'],
            $result['seed_rsvp_rows'],
        ));

        return $result;
    }

    protected function assertLocalCommandMode(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The database seeder command only targets the existing local Wedding; tests must pass an explicit synthetic target.');
        }
    }

    private function assertSafeDatabase(): string
    {
        $environment = app()->environment();
        $connectionName = (string) config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}");
        $expectedDatabase = match ($environment) {
            'local' => self::LOCAL_DATABASE,
            'testing' => self::TEST_DATABASE,
            default => null,
        };

        $expectedHostPort = $environment === 'testing' ? 3327 : 3306;
        if ($expectedDatabase === null
            || $connectionName !== 'mysql'
            || ($connectionConfig['host'] ?? null) !== '127.0.0.1'
            || (int) ($connectionConfig['port'] ?? 0) !== $expectedHostPort
            || filled($connectionConfig['url'] ?? null)
            || filled($connectionConfig['unix_socket'] ?? null)
            || ! empty($connectionConfig['read'] ?? [])
            || ! empty($connectionConfig['write'] ?? [])
            || ($connectionConfig['database'] ?? null) !== $expectedDatabase) {
            throw new LogicException('This seeder only runs against the allowlisted local [wedding-planner] or isolated testing [wedding_planner_testing] MySQL database.');
        }

        $connection = DB::connection($connectionName);
        $identity = $connection->selectOne('SELECT DATABASE() AS database_name, @@port AS server_port');

        // 3327 is the published host port; the container's MySQL server still
        // listens on 3306. Both must agree with the approved topology.
        if ($connection->getDriverName() !== 'mysql'
            || $identity?->database_name !== $expectedDatabase
            || (int) ($identity?->server_port ?? 0) !== 3306) {
            throw new LogicException('The active MySQL connection does not match the allowlisted Guest & RSVP testing database.');
        }

        return (string) $identity->database_name;
    }

    /**
     * @return array{0: User, 1: Wedding}
     */
    private function resolveTestingTarget(User $targetOwner, Wedding $targetWedding): array
    {
        if (! $targetOwner->exists || ! $targetWedding->exists) {
            throw new RuntimeException('The explicit testing Owner and Wedding must already be persisted.');
        }

        $ownerId = $targetOwner->getRawOriginal('id');
        $weddingId = $targetWedding->getRawOriginal('id');

        if (! $this->isSafeIdentifier($ownerId) || ! $this->isSafeWeddingIdentifier($weddingId)) {
            throw new RuntimeException('The explicit testing Owner and Wedding identifiers are invalid.');
        }

        $owner = User::query()->whereKey($ownerId)->lockForUpdate()->first();
        $wedding = Wedding::query()->whereKey($weddingId)->lockForUpdate()->first();

        if ($owner === null || ! $owner->isEligibleForWeddingInvitation()
            || ! is_string($owner->email) || preg_match('/\A[A-Z0-9._%+-]+@example\.test\z/i', $owner->email) !== 1) {
            throw new RuntimeException('The explicit testing Owner must be a persisted, eligible synthetic account.');
        }

        $hasOwnerMembership = WeddingMember::query()
            ->where('user_id', $owner->getKey())
            ->where('wedding_id', $weddingId)
            ->where('role', 'owner')
            ->exists();

        if ($wedding === null || ! $hasOwnerMembership) {
            throw new RuntimeException('The explicit testing Wedding must belong to the synthetic Owner and be eligible for Guest management.');
        }

        if ((string) $wedding->getKey() === '1') {
            throw new RuntimeException('The explicit testing Wedding must use a safe ID greater than 1.');
        }

        if ($wedding->onboarding_status !== 'completed'
            || ! app(GuestRsvpEligibility::class)->manageable(true, $wedding)) {
            throw new RuntimeException('The explicit testing Wedding must belong to the synthetic Owner and be eligible for Guest management.');
        }

        return [$owner, $wedding];
    }

    private function isSafeIdentifier(mixed $identifier): bool
    {
        if (! is_string($identifier) && ! is_int($identifier)) {
            return false;
        }

        $value = (string) $identifier;
        $maximum = (string) PHP_INT_MAX;

        return preg_match('/\A[1-9][0-9]*\z/', $value) === 1
            && (strlen($value) < strlen($maximum)
                || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) <= 0));
    }

    private function isSafeWeddingIdentifier(mixed $identifier): bool
    {
        if (! $this->isSafeIdentifier($identifier)) {
            return false;
        }

        $value = (string) $identifier;
        $maximum = '9007199254740991';

        return strlen($value) < strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) <= 0);
    }

    private function resolveOwner(): User
    {
        $owner = User::query()
            ->where('email', self::TARGET_OWNER_EMAIL)
            ->lockForUpdate()
            ->first();

        if ($owner === null || ! $owner->isEligibleForWeddingInvitation()) {
            throw new RuntimeException('The target Owner account is missing, inactive, or has an unverified email address.');
        }

        return $owner;
    }

    private function resolveWedding(User $owner): Wedding
    {
        $ownerWeddingIds = WeddingMember::query()
            ->where('user_id', $owner->getKey())
            ->where('role', 'owner')
            ->orderBy('wedding_id')
            ->pluck('wedding_id');

        $eligibility = app(GuestRsvpEligibility::class);
        $eligibleWeddings = Wedding::query()
            ->whereIn('id', $ownerWeddingIds)
            ->where('onboarding_status', 'completed')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (Wedding $wedding): bool => $eligibility->manageable(true, $wedding))
            ->values();

        $requestedWeddingId = $this->requestedWeddingId();

        if ($requestedWeddingId === null && $eligibleWeddings->count() > 1) {
            $weddingIds = $eligibleWeddings->map(fn (Wedding $wedding): string => (string) $wedding->getKey())->implode(', ');
            throw new RuntimeException("The target Owner has multiple eligible Weddings [{$weddingIds}]. Set GUEST_RSVP_DASHBOARD_WEDDING_ID to select one.");
        }

        if ($requestedWeddingId === null && $eligibleWeddings->count() === 1) {
            return $eligibleWeddings->first();
        }

        $wedding = $eligibleWeddings->first(
            fn (Wedding $candidate): bool => (string) $candidate->getKey() === $requestedWeddingId
        );

        if ($wedding === null) {
            throw new RuntimeException('No eligible Wedding matches the requested target Owner and GUEST_RSVP_DASHBOARD_WEDDING_ID.');
        }

        return $wedding;
    }

    private function requestedWeddingId(): ?string
    {
        $weddingId = getenv('GUEST_RSVP_DASHBOARD_WEDDING_ID');

        if ($weddingId === false || trim($weddingId) === '') {
            return null;
        }

        if (preg_match('/\A[1-9][0-9]*\z/', $weddingId) !== 1) {
            throw new LogicException('GUEST_RSVP_DASHBOARD_WEDDING_ID must be a positive decimal Wedding identifier.');
        }

        return $weddingId;
    }

    private function assertNoUnmanagedActiveGuests(Wedding $wedding): void
    {
        $conflicts = Guest::query()
            ->where('wedding_id', $wedding->getKey())
            ->whereNull('removed_at')
            ->where(function (Builder $query): void {
                $query->whereNull('guest_group')
                    ->orWhereNotIn('guest_group', self::SEED_GUEST_MARKERS);
            })
            ->orderBy('id')
            ->get(['id', 'guest_group']);

        if ($conflicts->isNotEmpty()) {
            $guestIds = $conflicts->map(fn (Guest $guest): string => (string) $guest->getKey())->implode(', ');
            throw new RuntimeException("Existing non-removed Guest records [{$guestIds}] affect the expected Dashboard metrics. No Guest or RSVP data was changed.");
        }
    }

    private function seedBaselineGuests(Wedding $wedding): void
    {
        $guests = [
            ['name' => 'Dashboard Test Baseline Attending 01', 'guest_group' => self::SEED_GUEST_MARKERS[0], 'phone' => '+6281234567801', 'status' => 'hadir', 'pax' => 2],
            ['name' => 'Dashboard Test Baseline Attending 02', 'guest_group' => self::SEED_GUEST_MARKERS[1], 'phone' => '+6281234567802', 'status' => 'hadir', 'pax' => 3],
            ['name' => 'Dashboard Test Baseline Attending 03', 'guest_group' => self::SEED_GUEST_MARKERS[2], 'phone' => '+6281234567803', 'status' => 'hadir', 'pax' => 3],
            ['name' => 'Dashboard Test Baseline Attending 04', 'guest_group' => self::SEED_GUEST_MARKERS[3], 'phone' => '+6281234567804', 'status' => 'hadir', 'pax' => 2],
            ['name' => 'Dashboard Test Baseline Declining 01', 'guest_group' => self::SEED_GUEST_MARKERS[4], 'phone' => '+6281234567805', 'status' => 'tidak_hadir', 'pax' => 0],
            ['name' => 'Dashboard Test Baseline Declining 02', 'guest_group' => self::SEED_GUEST_MARKERS[5], 'phone' => '+6281234567806', 'status' => 'tidak_hadir', 'pax' => 0],
        ];

        foreach ($guests as $definition) {
            $guest = $this->ensureGuest(
                $wedding,
                $definition['name'],
                $definition['guest_group'],
                $definition['phone'],
                false,
            );
            $this->ensureRsvp($guest, $definition['status'], $definition['pax']);
        }

        $removed = $this->ensureGuest(
            $wedding,
            'Dashboard Test Scenario Removed Guest',
            self::SEED_GUEST_MARKERS[6],
            '+6281234567807',
            true,
        );
        $this->ensureRsvp($removed, 'hadir', 5);
    }

    private function ensureGuest(Wedding $wedding, string $name, string $group, string $phone, bool $removed): Guest
    {
        $guest = $this->findSeedGuest($wedding, $group);

        if ($guest !== null) {
            $this->assertGuestIdentity($guest, $name, $phone);

            if (($guest->removed_at !== null) !== $removed
                || $guest->requires_reconfirmation
                || ($removed && ($guest->removal_reason_code !== 'ADMIN_CORRECTION' || $guest->moderation_version < 1))
                || (! $removed && ($guest->removal_reason_code !== null || $guest->moderation_version !== 0))) {
                throw new RuntimeException("The baseline testing Guest [{$group}] has an unexpected lifecycle state.");
            }

            return $guest;
        }

        $now = CarbonImmutable::now('UTC');
        $guest = (new Guest)->forceFill([
            'wedding_id' => $wedding->getKey(),
            'name' => $name,
            'guest_group' => $group,
            'relationship' => 'friend',
            'phone_number' => $phone,
            'phone_normalized' => app(NormalizeIndonesianPhone::class)->handle($phone),
            'phone_verified_at' => $now,
            'removed_at' => $removed ? $now : null,
            'removal_reason_code' => $removed ? 'ADMIN_CORRECTION' : null,
            'moderation_version' => $removed ? 1 : 0,
            'requires_reconfirmation' => false,
        ]);
        $guest->saveOrFail();

        return $guest;
    }

    private function ensurePendingScenarioGuest(Wedding $wedding): Guest
    {
        $guest = $this->findSeedGuest($wedding, self::PENDING_RECONFIRMATION_MARKER);

        if ($guest === null) {
            $guest = $this->ensureGuest(
                $wedding,
                'Dashboard Test Scenario Pending Reconfirmation Guest',
                self::PENDING_RECONFIRMATION_MARKER,
                '+6281234567809',
                true,
            );
        } else {
            $this->assertGuestIdentity(
                $guest,
                'Dashboard Test Scenario Pending Reconfirmation Guest',
                '+6281234567809',
            );

            $validRemovedState = $guest->removed_at !== null
                && $guest->removal_reason_code === 'ADMIN_CORRECTION'
                && $guest->moderation_version >= 1;
            $validPendingState = $guest->removed_at === null
                && $guest->requires_reconfirmation
                && $guest->removal_reason_code === 'ADMIN_CORRECTION'
                && $guest->moderation_version >= 2;

            if (! $validRemovedState && ! $validPendingState) {
                throw new RuntimeException('The pending-reconfirmation testing Guest has an unexpected lifecycle state.');
            }
        }

        $this->ensureRsvp($guest, 'hadir', 3);

        return $guest;
    }

    private function activatePendingScenario(User $owner, Wedding $wedding, Guest $guest): Guest
    {
        $this->assertNoScenarioOtpOrDeliveryRecords($wedding, $guest);

        if ($guest->removed_at !== null) {
            $guest = app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'restore');
        } elseif ($guest->reconfirmation_consumed_at !== null) {
            throw new RuntimeException('The pending-reconfirmation scenario has already been consumed and was left unchanged.');
        } elseif ($guest->reconfirmation_expires_at !== null
            && $guest->reconfirmation_expires_at->lessThanOrEqualTo(now('UTC'))) {
            $guest = app(ManageGuestModeration::class)->handle($owner, $wedding, $guest, 'reissue');
        } else {
            app(GuestReconfirmationGrant::class)->validate($wedding, $guest, now('UTC'));
        }

        if ($guest->removed_at !== null
            || ! $guest->requires_reconfirmation
            || $guest->reconfirmation_consumed_at !== null
            || $guest->reconfirmation_reserved_pax !== 3) {
            throw new RuntimeException('The pending-reconfirmation testing Guest does not have the expected valid pending state.');
        }

        return $guest;
    }

    private function keepPendingScenarioRemoved(Wedding $wedding, Guest $guest): void
    {
        if ($guest->removed_at !== null) {
            return;
        }

        if (! $guest->requires_reconfirmation || $guest->reconfirmation_reserved_pax !== 3) {
            throw new RuntimeException('The pending-reconfirmation Guest changed state; it was not removed or overwritten.');
        }

        $this->assertNoScenarioOtpOrDeliveryRecords($wedding, $guest);

        app(ManageGuestModeration::class)->prepareRemove(
            $guest,
            'ADMIN_CORRECTION',
            CarbonImmutable::now('UTC'),
            collect(),
        );
        $guest->saveOrFail();
    }

    private function assertNoScenarioOtpOrDeliveryRecords(Wedding $wedding, Guest $guest): void
    {
        $hasChallenge = PhoneVerificationChallenge::query()
            ->where('wedding_id', $wedding->getKey())
            ->where('phone_normalized', $guest->phone_normalized)
            ->exists();
        $hasDelivery = GuestMessageDelivery::query()
            ->where('guest_id', $guest->getKey())
            ->exists();

        if ($hasChallenge || $hasDelivery) {
            throw new RuntimeException('The seeded scenario has OTP or delivery records; no related records were changed.');
        }
    }

    private function findSeedGuest(Wedding $wedding, string $group): ?Guest
    {
        $matches = Guest::query()
            ->where('wedding_id', $wedding->getKey())
            ->where('guest_group', $group)
            ->get();

        if ($matches->count() > 1) {
            throw new RuntimeException("More than one testing Guest uses marker [{$group}].");
        }

        return $matches->first();
    }

    private function assertGuestIdentity(Guest $guest, string $name, string $phone): void
    {
        $normalizedPhone = app(NormalizeIndonesianPhone::class)->handle($phone);

        if ($guest->name !== $name
            || $guest->phone_number !== $phone
            || $guest->phone_normalized !== $normalizedPhone
            || $guest->phone_verified_at === null) {
            throw new RuntimeException("A testing Guest identity conflicts with its dedicated marker [{$guest->guest_group}].");
        }
    }

    private function ensureRsvp(Guest $guest, string $attendanceStatus, int $pax): Rsvp
    {
        $rsvp = Rsvp::query()->where('guest_id', $guest->getKey())->first();

        if ($rsvp !== null) {
            if ($rsvp->attendance_status !== $attendanceStatus
                || $rsvp->change_count !== 0
                || $rsvp->pax_confirmed !== $pax
                || $rsvp->responded_at === null
                || $rsvp->confirmed_at === null) {
                throw new RuntimeException("The RSVP for testing Guest [{$guest->guest_group}] differs from its expected fixture state.");
            }

            return $rsvp;
        }

        $now = CarbonImmutable::now('UTC');
        $rsvp = (new Rsvp)->forceFill([
            'guest_id' => $guest->getKey(),
            'attendance_status' => $attendanceStatus,
            'change_count' => 0,
            'responded_at' => $now,
            'pax_confirmed' => $pax,
            'confirmed_at' => $now,
        ]);
        $rsvp->saveOrFail();

        return $rsvp;
    }

    private function assertSeedRecordCounts(Wedding $wedding): void
    {
        $guests = Guest::query()
            ->where('wedding_id', $wedding->getKey())
            ->whereIn('guest_group', self::SEED_GUEST_MARKERS)
            ->get(['id']);

        $rsvpCount = Rsvp::query()->whereIn('guest_id', $guests->pluck('id'))->count();

        if ($guests->count() !== count(self::SEED_GUEST_MARKERS)
            || $rsvpCount !== count(self::SEED_GUEST_MARKERS)) {
            throw new RuntimeException('The seeded Guest & RSVP rows are incomplete or contain duplicate marker records.');
        }
    }

    /**
     * @param  array<string, bool|int>  $expected
     * @return array<string, mixed>
     */
    private function verifiedFixtureMetrics(Wedding $wedding, array $expected): array
    {
        $guests = Guest::query()
            ->where('wedding_id', $wedding->getKey())
            ->whereIn('guest_group', self::SEED_GUEST_MARKERS)
            ->with('rsvp')
            ->get();
        $active = $guests->filter(fn (Guest $guest): bool => $guest->removed_at === null);
        $pendingGroups = $active->filter(fn (Guest $guest): bool => $guest->requires_reconfirmation)->count();
        $validConfirmed = $active->filter(fn (Guest $guest): bool => $this->hasValidConfirmedRsvp($guest));
        $attending = $validConfirmed->filter(fn (Guest $guest): bool => $guest->rsvp?->attendance_status === 'hadir');
        $decliningGroups = $validConfirmed->filter(fn (Guest $guest): bool => $guest->rsvp?->attendance_status === 'tidak_hadir')->count();
        $reviewGroups = $active->filter(fn (Guest $guest): bool => ! $guest->requires_reconfirmation
            && $guest->rsvp !== null && ! $this->hasValidConfirmedRsvp($guest))->count();
        $withoutRsvp = $active->filter(fn (Guest $guest): bool => ! $guest->requires_reconfirmation && $guest->rsvp === null)->count();
        $totalGroups = $active->count();
        $actual = [
            'totalGroups' => $totalGroups,
            'attendingGroups' => $attending->count(),
            'decliningGroups' => $decliningGroups,
            'pendingGroups' => $pendingGroups + $withoutRsvp,
            'attendingPeople' => (int) $attending->sum(fn (Guest $guest): int => (int) $guest->rsvp?->pax_confirmed),
            'confirmationPercent' => $totalGroups === 0 ? 0 : intdiv($attending->count() * 100 + intdiv($totalGroups, 2), $totalGroups),
            'requiresReview' => $reviewGroups > 0,
        ];

        if ($actual !== $expected || $totalGroups !== $attending->count() + $decliningGroups + $pendingGroups + $withoutRsvp + $reviewGroups) {
            throw new RuntimeException('Persisted Guest and RSVP fixture metrics differ from the independent expected scenario.');
        }

        return $actual;
    }

    private function hasValidConfirmedRsvp(Guest $guest): bool
    {
        $rsvp = $guest->rsvp;

        if ($guest->removed_at !== null || $guest->requires_reconfirmation
            || $guest->phone_normalized === null || $guest->phone_verified_at === null
            || $rsvp === null || $rsvp->confirmed_at === null || ! in_array((int) $rsvp->change_count, [0, 1], true)
            || $rsvp->pax_confirmed === null) {
            return false;
        }

        return match ($rsvp->attendance_status) {
            'hadir' => $rsvp->pax_confirmed >= 1 && $rsvp->pax_confirmed <= 5,
            'tidak_hadir' => (int) $rsvp->pax_confirmed === 0,
            default => false,
        };
    }
}
