<?php

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Isolates a committed Wedding cycle fixture from RefreshDatabase's wrapper.
 * The outer test rolls back first, swaps in a committed transaction manager
 * so independent worker processes can read committed rows, and restores the
 * original manager on close().
 */
final class WeddingWriterFixture
{
    private static ?DatabaseTransactionsManager $testTransactions = null;

    public static function open(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'wedding_planner_testing') {
            throw new LogicException('Writer concurrency fixtures require the isolated testing database.');
        }
        DB::rollBack();
        self::$testTransactions = app('db.transactions');
        $committed = new DatabaseTransactionsManager;
        app()->instance('db.transactions', $committed);
        DB::connection()->setTransactionManager($committed);
    }

    public static function close(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->delete();
        Budget::query()->delete();
        BudgetCategory::query()->whereNotNull('wedding_id')->delete();
        DB::table('rsvps')->delete();
        DB::table('guest_message_deliveries')->delete();
        DB::table('event_guest')->delete();
        DB::table('phone_verification_challenges')->delete();
        DB::table('guests')->delete();
        WeddingInvitation::query()->delete();
        WeddingMember::query()->delete();
        Wedding::withTrashed()->forceDelete();
        User::query()->delete();
        if (self::$testTransactions !== null) {
            app()->instance('db.transactions', self::$testTransactions);
            DB::connection()->setTransactionManager(self::$testTransactions);
            self::$testTransactions = null;
        }
        DB::beginTransaction();
    }

    /** @return array{0: User, 1: Wedding, 2: WeddingInvitation, 3: string, 4: User} */
    public static function scenario(): array
    {
        $owner = User::factory()->create();
        $wedding = Wedding::factory()->create(['wedding_date' => '2030-12-31', 'wedding_end_date' => '2030-12-31', 'onboarding_status' => 'completed', 'status' => 'Planning']);
        $member = User::factory()->create();
        WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
        $token = bin2hex(random_bytes(32));
        $invitation = WeddingInvitation::factory()->create([
            'wedding_id' => $wedding->id,
            'invited_user_id' => $member->id,
            'invited_by_user_id' => $owner->id,
            'code_hash' => hash('sha256', $token),
        ]);

        return [$owner, $wedding, $invitation, $token, $member];
    }
}

function weddingWriterChild(string $operation, Wedding $wedding, array $data, ?string $barrierDir = null): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/WeddingResetWrite.php'), $operation, (string) $wedding->id, base64_encode(json_encode($data, JSON_THROW_ON_ERROR))], base_path(),
        ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '', 'WEDDING_DEADLOCK_BARRIER_DIR' => $barrierDir ?? '']);
    $process->setTimeout(30);

    return $process;
}

/** @return array{0: string, 1: string} */
function weddingWriterWait(Process $process): array
{
    $output = '';
    $deadline = hrtime(true) + 15_000_000_000;
    $process->start(function (string $type, string $chunk) use (&$output): void {
        $output .= $chunk;
    });
    while (true) {
        if (str_contains($output, 'ATTEMPT') && preg_match('/CONNECTION:(\\d+)/', $output, $matches)) {
            $waiting = DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits AS w JOIN performance_schema.threads AS t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [(int) $matches[1]]);
            if ((int) $waiting->waiting > 0) {
                return [$output, $process->getErrorOutput()];
            }
        }
        if (! $process->isRunning() || hrtime(true) > $deadline) {
            $process->stop();
            throw new RuntimeException('Wedding writer child did not prove an actual lock wait: '.$output);
        }
        usleep(10_000);
    }
}
