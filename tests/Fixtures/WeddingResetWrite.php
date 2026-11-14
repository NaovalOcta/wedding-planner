<?php

use App\Actions\Weddings\LeaveWedding;
use App\Actions\Weddings\RedeemWeddingInvitation;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\RevokeWeddingInvitation;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('weddingResetConcurrencyWorker') extends TestCase {};
$case->createApplication();
if (DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level !== 'REPEATABLE-READ') {
    throw new LogicException('Wedding Reset concurrency evidence requires the reviewed MySQL repeatable-read isolation.');
}
Carbon::setTestNow('2026-10-23 10:00:00 UTC');
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
$wedding = Wedding::withTrashed()->findOrFail((int) $argv[2]);
$data = json_decode(base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), 'for update') && (str_contains($sql, '`weddings`') || str_contains($sql, '`users`') || str_contains($sql, '`wedding_invitations`') || str_contains($sql, '`wedding_members`'))) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    $outcome = match ($argv[1]) {
        'redeem' => app(RedeemWeddingInvitation::class)->handle(User::findOrFail($data['member']), $data['token'], $data['expected_cycle']),
        'revoke-invitation' => app(RevokeWeddingInvitation::class)->handle($wedding, WeddingInvitation::query()->findOrFail((int) $data['invitation']), $data['expected_cycle']),
        'leave-wedding' => app(LeaveWedding::class)->handle(User::findOrFail($data['member']), $wedding, $data['expected_cycle']),
        'reset-wedding' => app(ResetWedding::class)->handle(User::findOrFail($data['actor']), $wedding, $data['expected_cycle']),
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
