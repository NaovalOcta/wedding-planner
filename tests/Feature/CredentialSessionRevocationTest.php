<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
});

function credentialSessionFor(User $user): string
{
    $id = Str::random(40);
    $guard = Auth::guard('web');
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'payload' => base64_encode(json_encode([$guard->getName() => $user->id, '_token' => Str::random(40)], JSON_THROW_ON_ERROR)),
        'last_activity' => time(),
    ]);

    return $id;
}

function credentialClient(TestCase $test, string $session, string $method, string $route, array $input = []): TestResponse
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    app('redirect')->setSession(app('session')->driver());
    $test->withCookie(config('session.cookie'), $session);

    return $test->{$method}(route($route), $input);
}

test('ordinary guests receive native login redirects with intended destinations and no session attribution', function (string $route) {
    credentialClient($this, Str::random(40), 'get', $route)
        ->assertRedirect(route('login.owner'))->assertSessionMissing('status')
        ->assertSessionHas('url.intended', route($route));

    $this->getJson(route($route))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    $this->assertGuest();
})->with(['profile.edit', 'security.edit', 'dashboard']);

test('expired authenticated database sessions receive an honest native login redirect', function () {
    $user = User::factory()->create();
    $session = credentialSessionFor($user);
    DB::table('sessions')->where('id', $session)->update(['last_activity' => time() - (config('session.lifetime') + 1) * 60]);

    credentialClient($this, $session, 'get', 'profile.edit')
        ->assertRedirect(route('login.owner'))->assertSessionMissing('status');

    $this->assertGuest();
    $this->assertModelExists($user);
});

test('password change revokes independent database sessions and old remember credentials only for its account', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $sessionC = credentialSessionFor($other);
    $oldRemember = $user->remember_token;
    $token = Password::createToken($user);
    $otherToken = Password::createToken($other);
    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertOk();
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
    credentialClient($this, $sessionC, 'get', 'profile.edit')->assertOk();

    credentialClient($this, $sessionA, 'put', 'user-password.update', [
        'current_password' => 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password',
    ])->assertRedirect(route('login'));

    expect(Hash::check('changed-password', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->remember_token)->not->toBe($oldRemember);
    expect(Password::tokenExists($user->fresh(), $token))->toBeFalse();
    expect(Password::tokenExists($other->fresh(), $otherToken))->toBeTrue();
    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertRedirect(route('login.owner'));
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertRedirect(route('login.owner'))->assertSessionMissing('status');
    credentialClient($this, $sessionC, 'get', 'profile.edit')->assertOk();
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    $this->withCookie(config('session.cookie'), Str::random(40))
        ->withCookie(Auth::guard('web')->getRecallerName(), $user->id.'|'.$oldRemember.'|'.Auth::guard('web')->hashPasswordForCookie($user->password))
        ->get(route('profile.edit'))->assertRedirect(route('login.owner'));
    credentialClient($this, Str::random(40), 'post', 'login.store', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    credentialClient($this, Str::random(40), 'post', 'login.store', ['email' => $user->email, 'password' => 'changed-password'])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
});

test('reset revokes database sessions and consumes its native token once', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $sessionC = credentialSessionFor($other);
    $oldRemember = $user->remember_token;
    $oldHash = $user->password;
    $token = Password::createToken($user);

    credentialClient($this, Str::random(40), 'post', 'password.update', [
        'email' => $user->email, 'token' => $token, 'password' => 'reset-password', 'password_confirmation' => 'reset-password',
    ])->assertRedirect(route('login'));

    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertRedirect(route('login.owner'));
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertRedirect(route('login.owner'));
    credentialClient($this, $sessionC, 'get', 'profile.edit')->assertOk();
    credentialClient($this, Str::random(40), 'post', 'password.update', [
        'email' => $user->email, 'token' => $token, 'password' => 'losing-password', 'password_confirmation' => 'losing-password',
    ])->assertSessionHasErrors('email');
    expect(Hash::check('reset-password', $user->fresh()->password))->toBeTrue();
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app('redirect')->setSession(app('session')->driver());
    $this->withCookie(config('session.cookie'), Str::random(40))
        ->withCookie(Auth::guard('web')->getRecallerName(), $user->id.'|'.$oldRemember.'|'.Auth::guard('web')->hashPasswordForCookie($oldHash))
        ->get(route('profile.edit'))->assertRedirect(route('login.owner'));
});

test('failed password changes preserve independent sessions remember credentials and recovery tokens', function (string $failure) {
    $user = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $token = Password::createToken($user);
    $password = $user->password;
    $remember = $user->remember_token;

    if ($failure === 'save') {
        User::saving(static fn (): false => false);
    } elseif ($failure === 'sessions' || $failure === 'tokens') {
        DB::connection()->beforeExecuting(static function (string $sql) use ($failure): void {
            $table = $failure === 'sessions' ? 'sessions' : 'password_reset_tokens';

            if (str_contains(strtolower($sql), 'delete from `'.$table.'`')) {
                throw new RuntimeException('Simulated credential cleanup failure.');
            }
        });
    }

    $input = ['current_password' => $failure === 'validation' ? 'wrong-password' : 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password'];

    if ($failure === 'validation') {
        credentialClient($this, $sessionA, 'put', 'user-password.update', $input)->assertSessionHasErrors('current_password');
    } else {
        $this->withoutExceptionHandling();
        expect(fn () => credentialClient($this, $sessionA, 'put', 'user-password.update', $input))->toThrow(RuntimeException::class);
        $this->withExceptionHandling();
    }

    expect($user->fresh()->password)->toBe($password);
    expect($user->fresh()->remember_token)->toBe($remember);
    expect(Password::tokenExists($user->fresh(), $token))->toBeTrue();
    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertOk();
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
})->with(['validation', 'save', 'sessions', 'tokens']);

test('a failed native reset persistence rolls back credentials sessions and token consumption', function (int $cancelledSave) {
    $user = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $token = Password::createToken($user);
    $password = $user->password;
    $remember = $user->remember_token;
    $saves = 0;
    User::saving(static function () use (&$saves, $cancelledSave): bool {
        return ++$saves !== $cancelledSave;
    });
    $this->withoutExceptionHandling();

    expect(fn () => credentialClient($this, Str::random(40), 'post', 'password.update', [
        'email' => $user->email, 'token' => $token, 'password' => 'reset-password', 'password_confirmation' => 'reset-password',
    ]))->toThrow(RuntimeException::class);
    $this->withExceptionHandling();

    expect($user->fresh()->password)->toBe($password);
    expect($user->fresh()->remember_token)->toBe($remember);
    expect(Password::tokenExists($user->fresh(), $token))->toBeTrue();
    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertOk();
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
})->with(['password write cancelled' => [1], 'completion write cancelled' => [2]]);

test('a failed native reset cleanup preserves the previous credential sessions and reusable token', function (string $table) {
    $user = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $token = Password::createToken($user);
    $password = $user->password;
    $remember = $user->remember_token;
    DB::connection()->beforeExecuting(static function (string $sql) use ($table): void {
        if (str_contains(strtolower($sql), 'delete from `'.$table.'`')) {
            throw new RuntimeException('Simulated reset cleanup failure.');
        }
    });
    $this->withoutExceptionHandling();

    expect(fn () => credentialClient($this, Str::random(40), 'post', 'password.update', [
        'email' => $user->email, 'token' => $token, 'password' => 'reset-password', 'password_confirmation' => 'reset-password',
    ]))->toThrow(RuntimeException::class);
    $this->withExceptionHandling();

    expect($user->fresh()->password)->toBe($password);
    expect($user->fresh()->remember_token)->toBe($remember);
    expect(Password::tokenExists($user->fresh(), $token))->toBeTrue();
    credentialClient($this, $sessionA, 'get', 'profile.edit')->assertOk();
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
})->with(['sessions', 'password_reset_tokens']);

test('a first password commit survives session-save failure and the old proof cannot overwrite it', function () {
    $user = User::factory()->googleOnly()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $payload = json_decode(base64_decode(DB::table('sessions')->where('id', $sessionA)->value('payload')), true, 512, JSON_THROW_ON_ERROR);
    $payload['first_local_password_proof'] = [
        'user_id' => $user->id,
        'subject' => $user->authenticationIdentities()->firstOrFail()->provider_user_id,
        'session' => hash('sha256', $sessionA),
        'operation' => 'first_local_password',
        'expires_at' => now()->addMinutes(5)->timestamp,
    ];
    DB::table('sessions')->where('id', $sessionA)->update(['payload' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))]);
    $failed = false;

    try {
        DB::commit();
        DB::connection()->beforeExecuting(static function (string $sql) use (&$failed): void {
            if (! $failed && str_starts_with(strtolower($sql), 'update `sessions`')) {
                $failed = true;
                throw new RuntimeException('Simulated post-commit session write failure.');
            }
        });
        $this->withoutExceptionHandling();
        expect(fn () => credentialClient($this, $sessionA, 'post', 'user-password.store', [
            'password' => 'first-password', 'password_confirmation' => 'first-password',
        ]))->toThrow(RuntimeException::class);
        $this->withExceptionHandling();
        expect(Hash::check('first-password', $user->fresh()->password))->toBeTrue();
        credentialClient($this, $sessionA, 'post', 'user-password.store', [
            'password' => 'replacement-password', 'password_confirmation' => 'replacement-password',
        ])->assertForbidden();
        credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
        expect(Hash::check('first-password', $user->fresh()->password))->toBeTrue();
    } finally {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();
        DB::beginTransaction();
    }
});

test('a regenerated session from an in-flight old request cannot restore access after password change', function () {
    $user = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
    $captured = base64_decode(DB::table('sessions')->where('id', $sessionB)->value('payload'));

    credentialClient($this, $sessionA, 'put', 'user-password.update', [
        'current_password' => 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password',
    ])->assertRedirect(route('login'));
    $regenerated = Str::random(40);
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', 120, app());
    $handler->write($regenerated, $captured);

    credentialClient($this, $regenerated, 'get', 'profile.edit')->assertRedirect(route('login.owner'))->assertSessionMissing('status');
});

test('concurrent credential requests accept only the first authorized commit', function (string $winner, string $loser, bool $failFirst, string $winningPassword) {
    $user = $winner === 'set' ? User::factory()->googleOnly()->create() : User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $token = $winner === 'set' ? null : Password::createToken($user);

    if ($winner === 'set') {
        foreach ([$sessionA, $sessionB] as $session) {
            $payload = json_decode(base64_decode(DB::table('sessions')->where('id', $session)->value('payload')), true, 512, JSON_THROW_ON_ERROR);
            $payload['first_local_password_proof'] = [
                'user_id' => $user->id,
                'subject' => $user->authenticationIdentities()->firstOrFail()->provider_user_id,
                'session' => hash('sha256', $session),
                'operation' => 'first_local_password',
                'expires_at' => now()->addMinutes(5)->timestamp,
            ];
            DB::table('sessions')->where('id', $session)->update(['payload' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))]);
        }
    }

    $inputFor = static fn (string $operation, string $password): array => match ($operation) {
        'change' => ['current_password' => 'password', 'password' => $password, 'password_confirmation' => $password],
        'reset' => ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password],
        'set' => ['password' => $password, 'password_confirmation' => $password],
    };
    $routeFor = static fn (string $operation): string => match ($operation) {
        'change' => 'user-password.update', 'reset' => 'password.update', 'set' => 'user-password.store',
    };
    $signal = tempnam(sys_get_temp_dir(), 'credential-barrier-');
    unlink($signal);
    $cookieSession = $loser === 'reset' ? Str::random(40) : $sessionB;
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'if (! $app->environment("testing") || Illuminate\\Support\\Facades\\DB::selectOne("SELECT DATABASE() AS db")->db !== "wedding_planner_testing") { exit(90); }'
        .'config(["session.driver" => "database", "cache.default" => "database"]);'
        .'Illuminate\\Support\\Facades\\DB::connection()->beforeExecuting(function ($sql) { if (str_contains(strtolower($sql), "for update") && str_contains($sql, "users")) { file_put_contents('.var_export($signal, true).', "ready"); } });'
        .'$cookieName = config("session.cookie"); $cookie = encrypt(Illuminate\\Cookie\\CookieValuePrefix::create($cookieName, app("encrypter")->getKey()).'.var_export($cookieSession, true).', false);'
        .'$request = Illuminate\\Http\\Request::create('.var_export(parse_url(route($routeFor($loser)), PHP_URL_PATH), true).', '.var_export($loser === 'change' ? 'PUT' : 'POST', true).', '.var_export($inputFor($loser, 'losing-password'), true).', [$cookieName => $cookie]);'
        .'$response = $kernel->handle($request); echo json_encode(["status" => $response->getStatusCode(), "message" => $request->session()->get("status"), "stale" => str_contains((string) $request->session()->get("status"), "Password akun telah berubah"), "invalid" => $request->session()->has("errors")]); $kernel->terminate($request, $response);';
    $process = null;

    try {
        DB::commit();
        DB::beginTransaction();
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database'])->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        expect(is_file($signal))->toBeTrue();
        if ($failFirst) {
            User::saving(static fn (): false => false);
            $this->withoutExceptionHandling();
            expect(fn () => credentialClient($this, $winner === 'reset' ? Str::random(40) : $sessionA, $winner === 'change' ? 'put' : 'post', $routeFor($winner), $inputFor($winner, $winningPassword)))
                ->toThrow(RuntimeException::class);
            $this->withExceptionHandling();
            DB::rollBack();
        } else {
            credentialClient($this, $winner === 'reset' ? Str::random(40) : $sessionA, $winner === 'change' ? 'put' : 'post', $routeFor($winner), $inputFor($winner, $winningPassword))
                ->assertSessionHasNoErrors()->assertRedirect();
            $winningRemember = $user->fresh()->remember_token;
            DB::commit();
        }

        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        $outcome = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        expect($outcome['status'])->toBe(! $failFirst && $loser === 'set' ? 403 : 302);
        expect($outcome['stale'])->toBe(! $failFirst && $loser === 'change');
        expect($outcome['invalid'])->toBe(! $failFirst && $loser === 'reset');
        if (! $failFirst && $loser === 'change') {
            expect($outcome['message'])->toBe("Password akun telah berubah\n\nPassword akun Anda telah berubah saat permintaan ini diproses, kemungkinan melalui sesi atau perangkat lain.\n\nDemi keamanan, silakan login kembali.\n\nJika Anda tidak melakukan atau tidak mengenali perubahan password tersebut, gunakan fitur Lupa Password untuk memulihkan akses dan segera hubungi tim dukungan melalui kanal resmi aplikasi.");
        }
        expect(Hash::check($failFirst ? 'losing-password' : $winningPassword, $user->fresh()->password))->toBeTrue();

        if (! $failFirst) {
            expect($user->fresh()->remember_token)->toBe($winningRemember);
        }

        if ($winner === 'set') {
            credentialClient($this, $sessionA, 'get', 'profile.edit')->assertOk();
            credentialClient($this, $sessionB, 'get', 'profile.edit')->assertOk();
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
        Password::deleteToken($user);
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();

        if (is_file($signal)) {
            unlink($signal);
        }

        DB::beginTransaction();
    }
})->with([
    'change against change' => ['change', 'change', false, 'winning-password'],
    'reset before stale change' => ['reset', 'change', false, 'winning-password'],
    'change invalidates competing reset' => ['change', 'reset', false, 'winning-password'],
    'same reset token twice' => ['reset', 'reset', false, 'winning-password'],
    'first local password twice' => ['set', 'set', false, 'winning-password'],
    'same password change still invalidates a competing snapshot' => ['change', 'change', false, 'password'],
    'failed change allows the waiting change to commit' => ['change', 'change', true, 'winning-password'],
    'failed reset leaves the waiting reset token usable' => ['reset', 'reset', true, 'winning-password'],
    'failed first password permits the other confirmed request' => ['set', 'set', true, 'winning-password'],
]);

test('an in-flight login using the old password cannot create a usable session after credential revocation', function () {
    $user = User::factory()->create();
    $sessionA = credentialSessionFor($user);
    $signal = tempnam(sys_get_temp_dir(), 'login-barrier-');
    $sessionFile = tempnam(sys_get_temp_dir(), 'login-result-');
    unlink($signal);
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'if (! $app->environment("testing") || Illuminate\\Support\\Facades\\DB::selectOne("SELECT DATABASE() AS db")->db !== "wedding_planner_testing") { exit(90); }'
        .'Illuminate\\Support\\Facades\\Event::listen(Illuminate\\Auth\\Events\\Login::class, function ($event) { file_put_contents('.var_export($signal, true).', "ready"); Illuminate\\Support\\Facades\\DB::transaction(function () use ($event) { App\\Models\\User::query()->whereKey($event->user->id)->lockForUpdate()->first(); }); });'
        .'$request = Illuminate\\Http\\Request::create("/login", "POST", '.var_export(['email' => $user->email, 'password' => 'password'], true).');'
        .'$response = $kernel->handle($request); file_put_contents('.var_export($sessionFile, true).', $request->session()->getId()); echo $response->getStatusCode(); $kernel->terminate($request, $response);';
    $process = null;

    try {
        DB::commit();
        DB::beginTransaction();
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database'])->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        expect(is_file($signal))->toBeTrue();
        credentialClient($this, $sessionA, 'put', 'user-password.update', [
            'current_password' => 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password',
        ])->assertRedirect(route('login'));
        DB::commit();
        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        expect($result->output())->toBe('302');
        credentialClient($this, file_get_contents($sessionFile), 'get', 'profile.edit')->assertRedirect(route('login.owner'));
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
        User::query()->whereKey($user->id)->delete();

        foreach ([$signal, $sessionFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        DB::beginTransaction();
    }
});

test('a pending photo removal reloads the latest state after replacement or permanent deletion commits', function (bool $deleteAccount) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    $unrelated = 'profile-photos/'.str_repeat('b', 40).'.jpg';
    $disk = Storage::disk('public');
    $disk->put($path, 'original photo');
    $disk->put($unrelated, 'unrelated photo');
    $user = User::factory()->create(['profile_photo' => $path]);
    $sessionA = credentialSessionFor($user);
    $sessionB = credentialSessionFor($user);
    $signal = tempnam(sys_get_temp_dir(), 'photo-barrier-');
    unlink($signal);
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'if (! $app->environment("testing") || Illuminate\\Support\\Facades\\DB::selectOne("SELECT DATABASE() AS db")->db !== "wedding_planner_testing") { exit(90); }'
        .'config(["filesystems.disks.public.root" => '.var_export($disk->path(''), true).']);'
        .'Illuminate\\Support\\Facades\\DB::connection()->beforeExecuting(function ($sql) { if (str_contains(strtolower($sql), "for update") && str_contains($sql, "users")) { file_put_contents('.var_export($signal, true).', "ready"); } });'
        .'$cookieName = config("session.cookie"); $cookie = encrypt(Illuminate\\Cookie\\CookieValuePrefix::create($cookieName, app("encrypter")->getKey()).'.var_export($sessionB, true).', false);'
        .'$request = Illuminate\\Http\\Request::create("/settings/profile/photo", "DELETE", [], [$cookieName => $cookie]); $response = $kernel->handle($request); echo $response->getStatusCode(); $kernel->terminate($request, $response);';
    $process = null;
    $queuedJob = null;

    try {
        DB::commit();
        DB::beginTransaction();
        $account = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database'])->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        expect(is_file($signal))->toBeTrue();

        if ($deleteAccount) {
            $account->forceFill(['account_status' => AccountStatus::Deactivated, 'deactivated_at' => now()->subDays(31)])->save();
            app(PermanentlyDeleteAccount::class)->handle($account);
            $queuedJob = DB::table('jobs')->sole()->id;
        } else {
            credentialClient($this, $sessionA, 'put', 'profile-photo.update', ['photo' => UploadedFile::fake()->image('replacement.jpg')])
                ->assertSessionHasNoErrors();
        }

        DB::commit();
        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        expect($result->output())->toBe($deleteAccount ? '404' : '302');
        $disk->assertExists($unrelated);

        if ($deleteAccount) {
            $this->assertModelMissing($user);
            $disk->assertExists($path);
            $this->assertDatabaseHas('jobs', ['id' => $queuedJob]);
        } else {
            expect($user->fresh()->profile_photo)->toBeNull();
            $disk->assertMissing($path);
            expect(count($disk->files('profile-photos')))->toBe(1);
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('jobs')->where('id', $queuedJob)->delete();
        User::query()->whereKey($user->id)->delete();

        if (is_file($signal)) {
            unlink($signal);
        }

        DB::beginTransaction();
    }
})->with(['replacement then removal' => [false], 'permanent deletion before stale removal' => [true]]);
