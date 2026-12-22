<?php

use App\Actions\Auth\PendingGoogleAccountLink;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['session.driver' => 'database', 'cache.default' => 'database']);
});

function galRaceSession(User $user, string $state): string
{
    $id = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'payload' => base64_encode(json_encode([
            Auth::guard('web')->getName() => $user->id,
            '_token' => Str::random(40),
            TrackAuthSessionVersion::SESSION_KEY => ['user_id' => $user->id, 'version' => (int) $user->auth_session_version],
            'google_auth_intent' => 'link',
            PendingGoogleAccountLink::SESSION_KEY => [
                'intent' => 'link',
                'operation_id' => Str::random(40),
                'user_id' => $user->id,
                'session_binding' => hash_hmac('sha256', $id, (string) config('app.key')),
                'credential_binding' => hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key')),
                'auth_session_version' => (int) $user->auth_session_version,
                'issued_at' => now()->timestamp,
                'expires_at' => now()->addMinutes(5)->timestamp,
                'state_hash' => hash('sha256', $state),
            ],
        ], JSON_THROW_ON_ERROR)),
        'last_activity' => time(),
    ]);

    return $id;
}

/**
 * @return array{process: Symfony\Component\Process\Process, signal: string, output: string}
 */
function galRaceWorker(string $sessionId, string $state, string $subject, string $go, ?string $googleEmail = null, string $signalNeedle = 'for update'): array
{
    $signal = tempnam(sys_get_temp_dir(), 'gal-race-signal-');
    $output = tempnam(sys_get_temp_dir(), 'gal-race-output-');
    unlink($signal);
    unlink($output);
    $googleEmail ??= 'race'.$subject.'@example.com';
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'\\Tests\\Support\\TestingDatabaseGuard::assertApproved($app);'
        .'config(["session.driver" => "database", "cache.default" => "database", "mail.default" => "array"]);'
        .'$noticeCount = 0; Illuminate\\Support\\Facades\\Event::listen(Illuminate\\Mail\\Events\\MessageSending::class, function () use (&$noticeCount) { $noticeCount++; });'
        .'$app->instance(Laravel\\Socialite\\Contracts\\Factory::class, new class implements Laravel\\Socialite\\Contracts\\Factory { public function driver($driver = null) { return new class implements Laravel\\Socialite\\Contracts\\Provider { public function redirect() { return redirect("https://accounts.google.com/"); } public function user() { return Laravel\\Socialite\\Two\\User::fake('.var_export(['id' => $subject, 'email' => $googleEmail, 'email_verified' => true], true).'); } }; } });'
        .'$signaled = false; Illuminate\\Support\\Facades\\DB::connection()->beforeExecuting(function ($sql) use (&$signaled) { if (! $signaled && str_contains(strtolower($sql), "for update") && str_contains($sql, "users") && str_contains($sql, '.var_export($signalNeedle, true).')) { $signaled = true; file_put_contents('.var_export($signal, true).', "ready"); $deadline = microtime(true) + 15; while (! is_file('.var_export($go, true).') && microtime(true) < $deadline) { usleep(10000); } } });'
        .'$cookieName = config("session.cookie"); $cookie = encrypt(Illuminate\\Cookie\\CookieValuePrefix::create($cookieName, app("encrypter")->getKey()).'.var_export($sessionId, true).', false);'
        .'$request = Illuminate\\Http\\Request::create("/auth/google/callback?state=".urlencode('.var_export($state, true).')."&code=code", "GET", [], [$cookieName => $cookie]);'
        .'$response = $kernel->handle($request); $errors = $request->session()->get("errors"); file_put_contents('.var_export($output, true).', json_encode(["status" => $response->getStatusCode(), "hasErrors" => $errors !== null, "errors" => $errors, "intent" => $request->session()->get("google_auth_intent"), "pending" => is_array($request->session()->get("google_account_link_pending")), "notices" => $noticeCount, "user" => $request->user()?->id])); $kernel->terminate($request, $response);';

    $process = Process::path(base_path())
        ->env(['SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'MAIL_MAILER' => 'array'])
        ->timeout(30)
        ->start([PHP_BINARY, '-r', $childCode]);

    return ['process' => $process, 'signal' => $signal, 'output' => $output];
}

test('concurrent Link claims produce exactly one committed identity', function (string $case) {
    $subjectA = 'race-subject-'.Str::random(8);
    $subjectB = 'race-subject-'.Str::random(8);
    $stateA = 'race-state-'.Str::random(20);
    $stateB = 'race-state-'.Str::random(20);
    $go = tempnam(sys_get_temp_dir(), 'gal-race-go-');
    unlink($go);
    $workers = [];
    $users = [];

    try {
        if ($case === 'same subject across users') {
            $users = [User::factory()->create(), User::factory()->create()];
            $sessionA = galRaceSession($users[0], $stateA);
            $sessionB = galRaceSession($users[1], $stateB);
        } else {
            $users = [User::factory()->create()];
            $sessionA = galRaceSession($users[0], $stateA);
            $sessionB = galRaceSession($users[0], $stateB);
        }

        // Workers need committed fixtures; the parent holds no lock so the
        // barrier below is the only thing keeping both attempts overlapping.
        DB::commit();
        DB::beginTransaction();

        $workers = [
            galRaceWorker($sessionA, $stateA, $subjectA, $go),
            galRaceWorker($sessionB, $stateB, $case === 'same subject across users' ? $subjectA : $subjectB, $go),
        ];

        $deadline = microtime(true) + 15;
        while ((! is_file($workers[0]['signal']) || ! is_file($workers[1]['signal']))
            && $workers[0]['process']->running() && $workers[1]['process']->running()
            && microtime(true) < $deadline) {
            usleep(10000);
        }

        if (! is_file($workers[0]['signal']) || ! is_file($workers[1]['signal'])) {
            $diagnostics = [];
            foreach ($workers as $index => $worker) {
                $result = $worker['process']->wait();
                $diagnostics[$index] = [
                    'exit' => $result->exitCode(),
                    'output' => $result->output(),
                    'error' => $result->errorOutput(),
                    'file' => is_file($worker['output']) ? file_get_contents($worker['output']) : null,
                ];
            }
            throw new RuntimeException(json_encode($diagnostics, JSON_PRETTY_PRINT));
        }

        expect(is_file($workers[0]['signal']))->toBeTrue()
            ->and(is_file($workers[1]['signal']))->toBeTrue();
        file_put_contents($go, 'go');

        $outcomes = [];
        foreach ($workers as $worker) {
            $result = $worker['process']->wait();
            expect($result->exitCode())->toBe(0);
            $outcomes[] = json_decode(file_get_contents($worker['output']), true, 512, JSON_THROW_ON_ERROR);
        }

        $identities = UserAuthenticationIdentity::query()
            ->whereIn('user_id', array_map(fn (User $user): int => $user->id, $users))
            ->get();

        expect($identities)->toHaveCount(1)
            ->and($outcomes)->toHaveCount(2)
            ->and(collect($outcomes)->where('hasErrors', true))->toHaveCount(1)
            ->and(collect($outcomes)->where('hasErrors', false))->toHaveCount(1)
            ->and(collect($outcomes)->where('hasErrors', true)->sole()['notices'])->toBe(0)
            ->and(collect($outcomes)->where('hasErrors', false)->sole()['notices'])->toBe(1)
            ->and(array_sum(array_column($outcomes, 'notices')))->toBe(1)
            ->and(array_sum(array_map(fn (User $user): int => (int) $user->fresh()->auth_session_version, $users)))->toBe(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        foreach ($workers as $worker) {
            if ($worker['process']->running()) {
                $worker['process']->stop();
            }
            foreach ([$worker['signal'], $worker['output']] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }

        if (is_file($go)) {
            unlink($go);
        }

        DB::table('sessions')->whereIn('user_id', array_map(fn (User $user): int => $user->id, $users))->delete();
        UserAuthenticationIdentity::query()->whereIn('user_id', array_map(fn (User $user): int => $user->id, $users))->delete();
        User::query()->whereIn('id', array_map(fn (User $user): int => $user->id, $users))->delete();
        DB::beginTransaction();
    }
})->with(['same subject across users', 'two subjects for one user']);

test('a concurrent local email ownership cannot be bypassed at the Link decision point', function () {
    $claimedEmail = 'claimed.'.Str::random(8).'@example.com';
    $subject = 'email-race-subject';
    $state = 'email-race-state';
    $go = tempnam(sys_get_temp_dir(), 'gal-email-go-');
    unlink($go);
    $worker = null;
    $linker = null;
    $owner = null;

    try {
        $linker = User::factory()->create();
        $session = galRaceSession($linker, $state);
        DB::commit();
        DB::beginTransaction();

        // This owner stays uncommitted until the worker is blocked on the
        // indexed email row lock, proving the Link decision sees the claim.
        $owner = User::factory()->create(['email' => $claimedEmail]);
        $worker = galRaceWorker($session, $state, $subject, $go, $claimedEmail, 'email');
        $deadline = microtime(true) + 15;

        while (! is_file($worker['signal']) && $worker['process']->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        expect(is_file($worker['signal']))->toBeTrue();

        DB::commit();
        file_put_contents($go, 'go');

        $result = $worker['process']->wait();
        expect($result->exitCode())->toBe(0);
        $outcome = json_decode(file_get_contents($worker['output']), true, 512, JSON_THROW_ON_ERROR);

        expect($outcome['hasErrors'])->toBeTrue()
            ->and($outcome['notices'])->toBe(0)
            ->and($linker->authenticationIdentities()->count())->toBe(0)
            ->and($linker->fresh()->auth_session_version)->toBe(0)
            ->and(User::query()->where('email', $claimedEmail)->count())->toBe(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($worker !== null && $worker['process']->running()) {
            $worker['process']->stop();
        }

        if ($worker !== null) {
            foreach ([$worker['signal'], $worker['output']] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }

        if (is_file($go)) {
            unlink($go);
        }

        $userIds = array_values(array_filter([$linker?->id, $owner?->id]));
        DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        UserAuthenticationIdentity::query()->whereIn('user_id', $userIds)->delete();
        User::query()->whereIn('id', $userIds)->delete();
        DB::beginTransaction();
    }
});
