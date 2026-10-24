<?php

use App\Actions\Guests\GuestOtpRequestBudget;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class IsolatedGuestVerification
{
    private static ?DatabaseTransactionsManager $testTransactions = null;

    private static bool $ownsFixtures = false;

    /** @var array<string, list<int|string>> */
    private static array $baseline = [];

    private static bool $hadMutex = false;

    public static function open(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'wedding_planner_testing') {
            throw new LogicException('Committed Guest fixtures require the isolated testing database.');
        }
        DB::rollBack();
        self::$testTransactions = app('db.transactions');
        $committedTransactions = new DatabaseTransactionsManager;
        app()->instance('db.transactions', $committedTransactions);
        DB::connection()->setTransactionManager($committedTransactions);
        foreach (['users', 'weddings', 'wedding_members', 'guests', 'rsvps', 'guest_message_deliveries', 'phone_verification_challenges', 'guest_otp_request_reservations', 'sessions'] as $table) {
            self::$baseline[$table] = DB::table($table)->pluck('id')->all();
        }
        self::$hadMutex = DB::table('cache_locks')->where('key', GuestOtpRequestBudget::MUTEX)->exists();
        self::$ownsFixtures = true;
    }

    public static function close(): void
    {
        if (! self::$ownsFixtures) {
            return;
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        self::created(GuestMessageDelivery::class)->delete();
        self::created(PhoneVerificationChallenge::class)->delete();
        self::created(Rsvp::class)->delete();
        self::created(Guest::class)->delete();
        self::created(WeddingMember::class)->delete();
        self::created(Wedding::class)->withTrashed()->forceDelete();
        self::created(User::class)->delete();
        self::rows('guest_otp_request_reservations')->delete();
        if (! self::$hadMutex) {
            DB::table('cache_locks')->where('key', GuestOtpRequestBudget::MUTEX)->delete();
        }
        self::rows('sessions')->delete();
        self::$ownsFixtures = false;
        if (self::$testTransactions !== null) {
            app()->instance('db.transactions', self::$testTransactions);
            DB::connection()->setTransactionManager(self::$testTransactions);
            self::$testTransactions = null;
        }
        DB::beginTransaction();
    }

    public static function rows(string $table): QueryBuilder
    {
        return DB::table($table)->whereNotIn('id', self::$baseline[$table] ?? []);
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

        return $model->newQuery()->whereNotIn('id', self::$baseline[$model->getTable()] ?? []);
    }

    public static function assertCount(TestCase $test, string $table, int $expected): void
    {
        $test->assertSame($expected, self::rows($table)->count(), 'Unexpected number of records created by this fixture in '.$table.'.');
    }
}

function guestOtpPhone(int $index): string
{
    return '+6281234'.str_pad((string) $index, 6, '0', STR_PAD_LEFT);
}
