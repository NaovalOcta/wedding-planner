<?php

use App\Actions\Auth\DeactivateAccount;
use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\VerifyGuestPhone;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$case = new class('guestOtpConcurrencyWorker') extends TestCase {};
$case->createApplication();
if (DB::selectOne('SELECT @@transaction_isolation AS isolation_level')->isolation_level !== 'REPEATABLE-READ') {
    throw new LogicException('Guest OTP concurrency evidence requires the reviewed MySQL repeatable-read isolation.');
}
$data = json_decode(base64_decode($argv[2], true), true, 512, JSON_THROW_ON_ERROR);
Carbon::setTestNow($data['now']);
config(['guest-rsvp.transport' => 'fake', 'cache.default' => 'database', 'session.driver' => 'database']);
app('session')->forgetDrivers();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains($sql, 'cache_locks') || (str_contains(strtolower($sql), 'for update') && (str_contains($sql, '`users`') || str_contains($sql, '`weddings`')))) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    if ($argv[1] === 'http-verify') {
        $request = Request::create(route('guest-phone-challenges.verify', absolute: false), 'POST', ['challenge_id' => $data['challenge'], 'code' => '012345'], [config('session.cookie') => $data['cookie']], [], ['HTTP_ACCEPT' => 'application/json']);
        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        echo 'RESULT:'.$response->getStatusCode()."\n";
    } else {
        $wedding = Wedding::query()->findOrFail($data['wedding']);
        if ($argv[1] === 'deactivate') {
            app(DeactivateAccount::class)->handle(User::query()->findOrFail($data['owner']));
        } elseif ($argv[1] === 'issue') {
            app(IssueGuestPhoneChallenge::class)->handle($wedding, $data['token'], $data['phone'], 'guest-session', 'initial', $data['ip'], '1');
        } else {
            app(VerifyGuestPhone::class)->handle($wedding, $data['token'], $data['challenge'], 'guest-session', 'initial', '012345', '1');
        }
        echo "RESULT:200\n";
    }
} catch (ValidationException) {
    echo "RESULT:422\n";
} catch (HttpExceptionInterface $exception) {
    echo 'RESULT:'.$exception->getStatusCode()."\n";
} catch (Throwable $exception) {
    echo 'RESULT:error:'.$exception::class."\n";
    exit(1);
}
