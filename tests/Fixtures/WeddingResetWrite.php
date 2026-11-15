<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Weddings\LeaveWedding;
use App\Actions\Weddings\RedeemWeddingInvitation;
use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\RevokeWeddingInvitation;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Models\Budget;
use App\Models\Checklist;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Test-only, bounded barrier for deliberate deadlock fault injection. The test
 * parent creates a `go-N` file once its adversarial transaction has taken the
 * Wedding root lock; this worker parks before its Nth users lock request until
 * the file appears. Waiting is capped so a broken harness fails loudly instead
 * of hanging the suite. Used only by the real-deadlock Reset retry-budget test.
 */
function weddingResetDeadlockBarrierWait(string $path, float $timeoutSeconds): void
{
    $deadline = hrtime(true) + (int) ($timeoutSeconds * 1_000_000_000);
    while (! file_exists($path)) {
        if (hrtime(true) > $deadline) {
            throw new RuntimeException('Wedding reset deadlock barrier timed out waiting for '.basename($path));
        }
        usleep(5_000);
    }
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('weddingResetConcurrencyWorker') extends TestCase {};
$case->createApplication();
if (DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level !== 'REPEATABLE-READ') {
    throw new LogicException('Wedding Reset concurrency evidence requires the reviewed MySQL repeatable-read isolation.');
}
Carbon::setTestNow('2026-10-23 10:00:00 UTC');
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
$connectionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
echo 'CONNECTION:'.$connectionId."\n";
$wedding = Wedding::withTrashed()->findOrFail((int) $argv[2]);
$data = json_decode(base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);
$barrierDir = getenv('WEDDING_DEADLOCK_BARRIER_DIR');
$barrierDir = is_string($barrierDir) && $barrierDir !== '' ? $barrierDir : null;
$usersAttempt = 0;
DB::connection()->beforeExecuting(function (string $sql) use ($barrierDir, &$usersAttempt): void {
    $normalized = strtolower($sql);
    if ($barrierDir !== null && str_contains($normalized, '`users`') && str_contains($normalized, 'for update')) {
        $usersAttempt++;
        weddingResetDeadlockBarrierWait($barrierDir.'/go-'.$usersAttempt, 12.0);
    }
    if (str_contains($normalized, 'for update') && (str_contains($sql, '`weddings`') || str_contains($sql, '`users`') || str_contains($sql, '`wedding_invitations`') || str_contains($sql, '`wedding_members`'))) {
        echo "ATTEMPT\n";
        flush();
    }
});
if ($barrierDir !== null) {
    DB::listen(function (QueryExecuted $query) use ($barrierDir, &$usersAttempt, $connectionId): void {
        $normalized = strtolower($query->sql);
        if (str_contains($normalized, '`users`') && str_contains($normalized, 'for update')) {
            file_put_contents($barrierDir.'/got-users-'.$usersAttempt, (string) $connectionId, LOCK_EX);
        }
    });
}
try {
    $outcome = match ($argv[1]) {
        'redeem' => app(RedeemWeddingInvitation::class)->handle(User::findOrFail($data['member']), $data['token'], $data['expected_cycle']),
        'revoke-invitation' => app(RevokeWeddingInvitation::class)->handle($wedding, WeddingInvitation::query()->findOrFail((int) $data['invitation']), $data['expected_cycle']),
        'leave-wedding' => app(LeaveWedding::class)->handle(User::findOrFail($data['member']), $wedding, $data['expected_cycle']),
        'reset-wedding' => app(ResetWedding::class)->handle(User::findOrFail($data['actor']), $wedding, $data['expected_cycle']),
        'account-delete' => app(PermanentlyDeleteAccount::class)->handle(User::findOrFail($data['actor'])),
        // The shared non-Guest writer fence, reproduced exactly as production executes it:
        // actor eligibility, root lock, membership recheck, cycle recheck, then the table write.
        'checklist-create' => DB::transaction(function () use ($data, $wedding): Checklist {
            $actor = User::query()->whereKey($data['actor'])->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $membership = WeddingMember::query()->where('user_id', $actor->id)->where('wedding_id', $locked->id)->lockForUpdate()->first();
            if ($membership === null) {
                throw new AuthorizationException;
            }
            app(RequireCurrentWeddingCycle::class)->handle($locked, (string) $data['expected_cycle']);

            $checklist = new Checklist;
            $checklist->wedding_id = $locked->id;
            $checklist->title = 'Race Checklist';
            $checklist->description = 'Race description';
            $checklist->saveOrFail();

            return $checklist;
        }, 3),
        'budget-create' => DB::transaction(function () use ($data, $wedding): Budget {
            $actor = User::query()->whereKey($data['actor'])->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $locked = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $membership = WeddingMember::query()->where('user_id', $actor->id)->where('wedding_id', $locked->id)->lockForUpdate()->first();
            if ($membership === null) {
                throw new AuthorizationException;
            }
            app(RequireCurrentWeddingCycle::class)->handle($locked, (string) $data['expected_cycle']);

            $budget = new Budget;
            $budget->wedding_id = $locked->id;
            $budget->budget_category_id = (int) $data['budget_category_id'];
            $budget->name = 'Race Budget';
            $budget->estimated_amount = 1000;
            $budget->currency = 'idr';
            $budget->notes = null;
            $budget->saveOrFail();

            return $budget;
        }, 3),
        default => throw new LogicException('Unknown operation: '.$argv[1]),
    };
    if (is_array($outcome)) {
        echo 'RESULT:'.$outcome['outcome']."\n";
        exit(0);
    }
    echo "RESULT:success\n";
} catch (StaleWeddingCycle) {
    echo "RESULT:stale\n";
} catch (ValidationException $exception) {
    echo 'RESULT:validation:'.implode(',', array_keys($exception->errors()))."\n";
} catch (AuthorizationException) {
    echo "RESULT:forbidden\n";
} catch (ModelNotFoundException) {
    echo "RESULT:missing\n";
} catch (QueryException $exception) {
    echo 'RESULT:database-error:'.($exception->errorInfo[0] ?? $exception->getCode()).':'.($exception->errorInfo[1] ?? 0)."\n";
    exit(1);
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception)."\n";
    exit(1);
}
