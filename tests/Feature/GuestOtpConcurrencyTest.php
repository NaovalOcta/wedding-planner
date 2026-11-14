<?php

use App\Actions\Auth\DeactivateAccount;
use App\Actions\Guests\GuestOtpRequestBudget;
use App\Actions\Guests\GuestRsvpSession;
use App\Actions\Guests\VerifyGuestPhone;
use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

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

/** @param array<string, mixed> $data */
function guestOtpWorker(string $operation, array $data): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/GuestOtpWrite.php'), $operation, base64_encode(json_encode(['now' => now('UTC')->format('Y-m-d H:i:s').' UTC', ...$data], JSON_THROW_ON_ERROR))], base_path(), ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '']);
    $output = '';
    $process->setTimeout(25)->start(function (string $type, string $chunk) use (&$output): void {
        $output .= $chunk;
    });
    $deadline = hrtime(true) + 15_000_000_000;
    while (true) {
        $running = $process->isRunning();
        if (str_contains($output, 'ATTEMPT') && preg_match('/CONNECTION:(\d+)/', $output, $matches)) {
            try {
                $waiting = DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits AS w JOIN performance_schema.threads AS t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [(int) $matches[1]]);
            } catch (Throwable $exception) {
                $process->stop();

                throw new RuntimeException('OTP worker lock wait could not be verified via performance_schema: '.$exception->getMessage(), 0, $exception);
            }
            if ((int) $waiting->waiting > 0) {
                return $process;
            }
        }
        if (! $running || hrtime(true) > $deadline) {
            $process->stop();
            throw new RuntimeException('OTP worker did not prove its actual database lock wait: '.$output.$process->getErrorOutput());
        }
        usleep(10_000);
    }
}

function holdGuestOtpMutex(): void
{
    DB::table('cache_locks')->insertOrIgnore(['key' => GuestOtpRequestBudget::MUTEX, 'owner' => 'guest-rsvp', 'expiration' => now()->addHours(48)->timestamp]);
    DB::beginTransaction();
    DB::table('cache_locks')->where('key', GuestOtpRequestBudget::MUTEX)->lockForUpdate()->firstOrFail();
}

test('I07 separate processes cannot over-reserve the final approved phone IP Wedding or global budget', function (string $scope, int $limit) {
    [, $wedding, $token] = guestRsvpContext();
    [, $foreign, $foreignToken] = guestRsvpContext();
    $phone = '+6281234567890';
    $ip = '192.0.2.1';
    $digest = fn (string $value): string => hash_hmac('sha256', $value, Crypt::getKey());
    $rows = [];
    for ($index = 0; $index < $limit - 1; $index++) {
        $rows[] = ['wedding_key' => $digest('wedding|'.(in_array($scope, ['phone', 'day', 'wedding'], true) ? $wedding->id : 10000 + $index)),
            'phone_key' => $digest(in_array($scope, ['phone', 'day'], true) ? 'phone|'.$wedding->id.'|'.$phone : 'phone|seed|'.$index),
            'ip_key' => $digest($scope === 'ip' ? 'ip|'.$ip : 'ip|seed|'.$index),
            'reserved_at' => now()->subMinutes($scope === 'day' ? 16 : 2)->format('Y-m-d H:i:s.u')];
    }
    DB::table('guest_otp_request_reservations')->insert($rows);
    $first = null;
    $second = null;
    try {
        holdGuestOtpMutex();
        $first = guestOtpWorker('issue', ['wedding' => $wedding->id, 'token' => $token, 'phone' => $phone, 'ip' => $ip]);
        $secondWedding = in_array($scope, ['ip', 'global'], true) ? $foreign : $wedding;
        $second = guestOtpWorker('issue', ['wedding' => $secondWedding->id, 'token' => $secondWedding->id === $foreign->id ? $foreignToken : $token,
            'phone' => in_array($scope, ['phone', 'day'], true) ? '081234567890' : '+6281234567891', 'ip' => $scope === 'ip' ? $ip : '192.0.2.2']);
        DB::commit();
        $results = [];
        foreach ([$first, $second] as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            preg_match('/RESULT:(\d+)/', $process->getOutput(), $matches);
            $results[] = (int) ($matches[1] ?? 0);
        }
        sort($results);
        expect($results)->toBe([200, 429]);
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', $limit);
        IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 1);
    } finally {
        $first?->stop();
        $second?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
})->with([['phone', 3], ['day', 10], ['ip', 30], ['wedding', 100], ['global', 500]]);

test('I07 verification committing before resend cannot retain incomplete old proof authority', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);
    $this->travel(60)->seconds();
    $process = null;
    try {
        DB::beginTransaction();
        User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
        $process = guestOtpWorker('issue', ['wedding' => $wedding->id, 'token' => $token, 'phone' => '081234567890', 'ip' => '192.0.2.1']);
        app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1');
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:200');
        expect($challenge->fresh()->verified_at)->not->toBeNull();
        expect($challenge->fresh()->invalidated_at)->not->toBeNull();
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});

test('I07 resend committing before old-code verification refuses the old challenge', function () {
    [, $wedding, $token] = guestRsvpContext();
    $challenge = guestPhoneChallenge($wedding);
    $this->travel(60)->seconds();
    $resend = null;
    $verify = null;
    try {
        holdGuestOtpMutex();
        $resend = guestOtpWorker('issue', ['wedding' => $wedding->id, 'token' => $token, 'phone' => '081234567890', 'ip' => '192.0.2.1']);
        $verify = guestOtpWorker('verify', ['wedding' => $wedding->id, 'token' => $token, 'challenge' => $challenge->id]);
        DB::commit();
        foreach ([$resend, $verify] as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        }
        expect($resend->getOutput())->toContain('RESULT:200');
        expect($verify->getOutput())->toContain('RESULT:422');
        expect($challenge->fresh()->verified_at)->toBeNull();
        expect($challenge->fresh()->invalidated_at)->not->toBeNull();
    } finally {
        $resend?->stop();
        $verify?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});

test('I07 independent HTTP processes serialize the same server session without losing a committed proof', function () {
    [, $wedding, $token] = guestRsvpContext();
    config(['cache.default' => 'database', 'session.driver' => 'database']);
    app('session')->forgetDrivers();
    $store = app('session')->driver();
    $store->setId(Str::random(40));
    $store->start();
    $request = Request::create('/guest-rsvp');
    $request->setLaravelSession($store);
    $session = app(GuestRsvpSession::class);
    $session->enter($request, $wedding, $token);
    $context = $session->get($request);
    $challenge = guestPhoneChallenge($wedding, session: $context['binding']);
    $session->put($request, [...$context, 'challenge_id' => $challenge->id, 'purpose' => 'initial']);
    $store->save();
    $id = $store->getId();
    $cookie = Crypt::encryptString(CookieValuePrefix::create(config('session.cookie'), Crypt::getKey()).$id);
    $lease = Cache::store('database')->lock('session:'.$id, 180);
    expect($lease->get())->toBeTrue();
    $lockKey = DB::table('cache_locks')->where('owner', $lease->owner())->value('key');
    $first = null;
    $second = null;
    try {
        DB::beginTransaction();
        DB::table('cache_locks')->where('key', $lockKey)->lockForUpdate()->firstOrFail();
        $first = guestOtpWorker('http-verify', ['cookie' => $cookie, 'challenge' => $challenge->id]);
        $second = guestOtpWorker('http-verify', ['cookie' => $cookie, 'challenge' => $challenge->id]);
        $lease->release();
        DB::commit();
        $statuses = [];
        foreach ([$first, $second] as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            preg_match('/RESULT:(\d+)/', $process->getOutput(), $matches);
            $statuses[] = (int) ($matches[1] ?? 0);
        }
        sort($statuses);
        expect($statuses)->toBe([200, 422]);
        $store->setId($id);
        $store->start();
        $context = $session->authority($request);
        expect(hash('sha256', $context['proof']))->toBe($challenge->fresh()->proof_digest);
    } finally {
        $first?->stop();
        $second?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $lease->release();
    }
});

test('D03 Owner deactivation committing before issuance refuses pending access under the User lock', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $process = null;
    try {
        DB::beginTransaction();
        User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        $process = guestOtpWorker('issue', ['wedding' => $wedding->id, 'token' => $token, 'phone' => '081234567890', 'ip' => '192.0.2.1']);
        app(DeactivateAccount::class)->handle($owner);
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:422');
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
        IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});

test('D03 issuance committing before Owner deactivation preserves accounting but cannot grant later authority', function () {
    [$owner, $wedding, $token] = guestRsvpContext();
    $issue = null;
    $deactivate = null;
    try {
        holdGuestOtpMutex();
        $issue = guestOtpWorker('issue', ['wedding' => $wedding->id, 'token' => $token, 'phone' => '081234567890', 'ip' => '192.0.2.1']);
        $deactivate = guestOtpWorker('deactivate', ['wedding' => $wedding->id, 'owner' => $owner->id]);
        DB::commit();
        foreach ([$issue, $deactivate] as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            expect($process->getOutput())->toContain('RESULT:200');
        }
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
        $challenge = IsolatedGuestVerification::created(PhoneVerificationChallenge::class)->sole();
        try {
            app(VerifyGuestPhone::class)->handle($wedding, $token, $challenge->id, 'guest-session', 'initial', '012345', '1');
            $this->fail('A deactivated Owner must not grant verification authority.');
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['invitation']);
        }
        expect($challenge->fresh()->verified_at)->toBeNull();
    } finally {
        $issue?->stop();
        $deactivate?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});
