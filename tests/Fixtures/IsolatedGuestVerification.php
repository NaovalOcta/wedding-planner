<?php

use App\Actions\Guests\GuestOtpRequestBudget;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class IsolatedGuestVerification
{
    /** @var list<string> */
    private const TABLES = [
        'users',
        'weddings',
        'wedding_members',
        'guests',
        'rsvps',
        'guest_message_deliveries',
        'phone_verification_challenges',
        'guest_otp_request_reservations',
        'sessions',
    ];

    private static ?DatabaseTransactionsManager $testTransactions = null;

    private static int $testTransactionLevel = 0;

    private static bool $ownsFixtures = false;

    private static bool $cleanupFailed = false;

    /** @var array<string, array{ids: list<int|string>, fingerprint: string}> */
    private static array $baseline = [];

    private static string $mutexTable = 'cache_locks';

    /** @var array<string, mixed>|null */
    private static ?array $mutexPreimage = null;

    /**
     * Open committed test fixtures only at a reviewed empty root transaction boundary.
     *
     * The caller must exclusively own the disposable test database and must not have pending
     * writes or transaction callbacks in the root transaction.
     */
    public static function open(): void
    {
        if (self::$cleanupFailed) {
            throw new LogicException('A previous committed Guest fixture cleanup failed; stop this test process.');
        }

        if (self::$ownsFixtures) {
            return;
        }

        if (! app()->environment('testing') || ! RefreshDatabaseState::$migrated
            || DB::connection()->getDriverName() !== 'mysql'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'wedding_planner_testing') {
            throw new LogicException('Committed Guest fixtures require the isolated testing database.');
        }

        $connection = DB::connection();
        $testTransactions = app('db.transactions');
        $testTransactionLevel = $connection->transactionLevel();

        if (! $testTransactions instanceof DatabaseTransactionsManager || $testTransactionLevel !== 1) {
            throw new LogicException('Committed Guest fixtures require one root transaction from a RefreshDatabase test.');
        }

        $pendingTransactions = $testTransactions->getPendingTransactions();
        $rootTransaction = $pendingTransactions->first();

        if ($pendingTransactions->count() !== 1 || $rootTransaction === null
            || $rootTransaction->connection !== $connection->getName() || $rootTransaction->level !== 1
            || $rootTransaction->getCallbacks() !== [] || $rootTransaction->getCallbacksForRollback() !== []
            || $testTransactions->getCommittedTransactions()->isNotEmpty()) {
            throw new LogicException('Committed Guest fixtures require an empty root transaction with no pending callbacks.');
        }

        $mutexTable = (string) (config('cache.stores.database.lock_table') ?? 'cache_locks');

        try {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            $committedTransactions = new DatabaseTransactionsManager;
            app()->instance('db.transactions', $committedTransactions);
            $connection->setTransactionManager($committedTransactions);

            $baseline = self::snapshotTables();
            $mutex = DB::table($mutexTable)->where('key', GuestOtpRequestBudget::MUTEX)->first();

            self::$testTransactions = $testTransactions;
            self::$testTransactionLevel = $testTransactionLevel;
            self::$baseline = $baseline;
            self::$mutexTable = $mutexTable;
            self::$mutexPreimage = $mutex === null ? null : (array) $mutex;
            self::$ownsFixtures = true;
        } catch (Throwable $exception) {
            try {
                self::restoreTransactionState($testTransactions, $connection, $testTransactionLevel);
            } catch (Throwable $restoreException) {
                self::$cleanupFailed = true;
                self::clearFixtureState();

                throw new RuntimeException('Could not restore the Guest fixture transaction boundary.', 0, $restoreException);
            }

            self::clearFixtureState();

            throw $exception;
        }
    }

    public static function close(): void
    {
        if (! self::$ownsFixtures) {
            return;
        }

        $connection = DB::connection();
        $testTransactions = self::$testTransactions;
        $testTransactionLevel = self::$testTransactionLevel;
        $errors = [];
        $attempt = static function (callable $operation) use (&$errors): void {
            try {
                $operation();
            } catch (Throwable $exception) {
                $errors[] = $exception;
            }
        };

        try {
            $attempt(static function () use ($connection): void {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            });

            foreach ([
                static fn () => self::created(GuestMessageDelivery::class)->delete(),
                static fn () => self::created(PhoneVerificationChallenge::class)->delete(),
                static fn () => self::created(Rsvp::class)->delete(),
                static fn () => self::created(Guest::class)->delete(),
                static fn () => self::created(WeddingMember::class)->delete(),
                static fn () => self::created(Wedding::class)->withTrashed()->forceDelete(),
                static fn () => self::created(User::class)->delete(),
                static fn () => self::rows('guest_otp_request_reservations')->delete(),
                static fn () => self::restoreMutexPreimage(),
                static fn () => self::rows('sessions')->delete(),
                static fn () => self::assertBaselineRestored(),
                static fn () => self::assertMutexPreimageRestored(),
            ] as $operation) {
                $attempt($operation);
            }
        } finally {
            if (! $testTransactions instanceof DatabaseTransactionsManager) {
                $errors[] = new LogicException('The original Guest fixture transaction manager is unavailable.');
            } else {
                $attempt(static function () use ($testTransactions, $connection, $testTransactionLevel): void {
                    self::restoreTransactionState($testTransactions, $connection, $testTransactionLevel);
                });
            }
        }

        if ($testTransactions instanceof DatabaseTransactionsManager
            && (app('db.transactions') !== $testTransactions || $connection->transactionLevel() !== $testTransactionLevel)) {
            $errors[] = new LogicException('The original Guest fixture transaction boundary was not restored.');
        }

        if ($errors !== []) {
            self::$cleanupFailed = true;
            self::clearFixtureState();

            throw new RuntimeException('Committed Guest fixture cleanup or transaction restoration failed; stop this test process.', 0, $errors[0]);
        }

        self::clearFixtureState(clearBaseline: false);
    }

    public static function rows(string $table): QueryBuilder
    {
        return DB::table($table)->whereNotIn('id', self::$baseline[$table]['ids'] ?? []);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return Builder<T>
     */
    public static function created(string $class): Builder
    {
        $model = new $class;

        return $model->newQuery()->whereNotIn('id', self::$baseline[$model->getTable()]['ids'] ?? []);
    }

    public static function assertCount(TestCase $test, string $table, int $expected): void
    {
        $test->assertSame($expected, self::rows($table)->count(), 'Unexpected number of records created by this fixture in '.$table.'.');
    }

    /**
     * @return array<string, array{ids: list<int|string>, fingerprint: string}>
     */
    private static function snapshotTables(): array
    {
        $snapshots = [];

        foreach (self::TABLES as $table) {
            $snapshots[$table] = self::snapshotTable($table);
        }

        return $snapshots;
    }

    /**
     * @return array{ids: list<int|string>, fingerprint: string}
     */
    private static function snapshotTable(string $table): array
    {
        $records = DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        return [
            'ids' => array_map(static fn (array $record): int|string => $record['id'], $records),
            'fingerprint' => hash('sha256', serialize($records)),
        ];
    }

    private static function restoreMutexPreimage(): void
    {
        DB::table(self::$mutexTable)->where('key', GuestOtpRequestBudget::MUTEX)->delete();

        if (self::$mutexPreimage !== null) {
            DB::table(self::$mutexTable)->insert(self::$mutexPreimage);
        }
    }

    private static function assertBaselineRestored(): void
    {
        foreach (self::$baseline as $table => $baseline) {
            if (self::snapshotTable($table) !== $baseline) {
                throw new LogicException('Committed Guest fixture cleanup did not restore table '.$table.' to its preimage.');
            }
        }
    }

    private static function assertMutexPreimageRestored(): void
    {
        $row = DB::table(self::$mutexTable)->where('key', GuestOtpRequestBudget::MUTEX)->first();
        $actual = $row === null ? null : self::normalizeRow((array) $row);
        $expected = self::$mutexPreimage === null ? null : self::normalizeRow(self::$mutexPreimage);

        if ($actual !== $expected) {
            throw new LogicException('Committed Guest fixture cleanup did not restore the OTP mutex preimage.');
        }
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeRow(array $row): array
    {
        ksort($row);

        return $row;
    }

    private static function restoreTransactionState(DatabaseTransactionsManager $manager, Connection $connection, int $transactionLevel): void
    {
        app()->instance('db.transactions', $manager);
        $connection->setTransactionManager($manager);

        while ($connection->transactionLevel() > $transactionLevel) {
            $connection->rollBack();
        }

        while ($connection->transactionLevel() < $transactionLevel) {
            $connection->beginTransaction();
        }
    }

    private static function clearFixtureState(bool $clearBaseline = true): void
    {
        self::$testTransactions = null;
        self::$testTransactionLevel = 0;
        self::$ownsFixtures = false;

        if ($clearBaseline) {
            self::$baseline = [];
        }

        self::$mutexTable = 'cache_locks';
        self::$mutexPreimage = null;
    }
}

function guestOtpPhone(int $index): string
{
    return '+6281234'.str_pad((string) $index, 6, '0', STR_PAD_LEFT);
}
