<?php

use App\Actions\Auth\ResolveGoogleUser;
use App\Actions\Auth\TrackAuthSessionVersion;
use App\Actions\Auth\UnlinkGoogleIdentity;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
});

function galVersionSession(User $user, string $id, ?array $proof = null): void
{
    $data = [
        Auth::guard('web')->getName() => $user->id,
        '_token' => Str::random(40),
    ];

    if ($proof !== null) {
        $data[TrackAuthSessionVersion::SESSION_KEY] = $proof;
    }

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'payload' => base64_encode(json_encode($data, JSON_THROW_ON_ERROR)),
        'last_activity' => time(),
    ]);
}

function galVersionClient(TestCase $test, string $session, string $route = 'profile.edit', string $method = 'get', array $input = []): TestResponse
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    app('redirect')->setSession(app('session')->driver());
    $test->withCookie(config('session.cookie'), $session);

    return $test->{$method}(route($route), $input);
}

test('an unstamped legacy session initializes only while the authoritative epoch is zero', function () {
    $user = User::factory()->create();
    $session = Str::random(40);
    galVersionSession($user, $session);

    galVersionClient($this, $session)->assertOk();

    expect(app('session')->get(TrackAuthSessionVersion::SESSION_KEY))->toBe(['user_id' => $user->id, 'version' => 0]);
});

test('missing malformed or mismatched epoch stamps fail closed once the version is above zero', function (?array $proof) {
    $user = User::factory()->create();
    $user->forceFill(['auth_session_version' => 1])->save();
    $session = Str::random(40);
    galVersionSession($user, $session, $proof);

    galVersionClient($this, $session)->assertRedirect(route('login.owner'));

    $this->assertGuest();
})->with([
    'missing' => [null],
    'malformed' => [['user_id' => 'not-an-int', 'version' => 0]],
    'mismatched' => [['user_id' => 0, 'version' => 0]],
]);

test('a matching epoch stamp authorizes the session', function () {
    $user = User::factory()->create();
    $user->forceFill(['auth_session_version' => 2])->save();
    $session = Str::random(40);
    galVersionSession($user, $session, ['user_id' => $user->id, 'version' => 2]);

    galVersionClient($this, $session)->assertOk();
});

test('a restored old session row cannot authorize after a committed GAL change', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $staleSession = Str::random(40);
    galVersionSession($user, $staleSession, ['user_id' => $user->id, 'version' => 0]);
    $initiating = Str::random(40);
    galVersionSession($user, $initiating, ['user_id' => $user->id, 'version' => 0]);

    galVersionClient($this, $initiating, 'security.google.unlink', 'post', ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));

    $freshRemember = $user->fresh()->remember_token;
    galVersionClient($this, $staleSession)->assertRedirect(route('login.owner'));

    expect($user->fresh()->remember_token)->toBe($freshRemember)
        ->and($user->fresh()->auth_session_version)->toBe(1);
});

test('an old remember credential cannot authenticate after a committed GAL change', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $oldRemember = $user->remember_token;

    $this->actingAs($user)
        ->post(route('security.google.unlink'), ['current_password' => 'password'])
        ->assertRedirect(route('security.edit'));
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    $this->post(route('logout'));

    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    $this->withCookie(config('session.cookie'), Str::random(40))
        ->withCookie(Auth::guard('web')->getRecallerName(), $user->id.'|'.$oldRemember.'|'.Auth::guard('web')->hashPasswordForCookie($user->password))
        ->get(route('profile.edit'))
        ->assertRedirect(route('login.owner'));
    $this->assertGuest();
});

test('an in-flight manual or remember login validated before a GAL change cannot persist a usable session', function (string $method) {
    $user = User::factory()->withGoogleIdentity()->create();
    $oldRemember = $user->remember_token;
    $oldPasswordHash = $user->password;
    $recallerName = Auth::guard('web')->getRecallerName();
    $recaller = $user->id.'|'.$oldRemember.'|'.Auth::guard('web')->hashPasswordForCookie((string) $oldPasswordHash);
    $recallerCookie = encrypt(CookieValuePrefix::create($recallerName, app('encrypter')->getKey()).$recaller, false);
    $signal = tempnam(sys_get_temp_dir(), 'gal-login-barrier-');
    $go = tempnam(sys_get_temp_dir(), 'gal-login-go-');
    $sessionFile = tempnam(sys_get_temp_dir(), 'gal-login-result-');
    unlink($signal);
    unlink($go);
    $requestCode = $method === 'manual'
        ? '$request = Illuminate\\Http\\Request::create("/login", "POST", '.var_export(['email' => $user->email, 'password' => 'password'], true).');'
        : '$request = Illuminate\\Http\\Request::create("/settings/profile", "GET", [], ['.var_export($recallerName, true).' => '.var_export($recallerCookie, true).']);';
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'\\Tests\\Support\\TestingDatabaseGuard::assertApproved($app);'
        .'config(["session.driver" => "database", "cache.default" => "database"]);'
        .'$app->bind(App\\Listeners\\RecordAuthenticatedSessionVersion::class, function () { return new class('.var_export($signal, true).', '.var_export($go, true).') extends App\\Listeners\\RecordAuthenticatedSessionVersion { public function __construct(private string $signalPath, private string $goPath) {} public function handle(Illuminate\\Auth\\Events\\Login $event): void { file_put_contents($this->signalPath, "ready"); $deadline = microtime(true) + 10; while (! is_file($this->goPath) && microtime(true) < $deadline) { usleep(10000); } parent::handle($event); } }; });'
        .$requestCode
        .'$response = $kernel->handle($request); file_put_contents('.var_export($sessionFile, true).', app("session")->driver()->getId()); echo json_encode(["status" => $response->getStatusCode(), "location" => $response->headers->get("Location"), "check" => Illuminate\\Support\\Facades\\Auth::check(), "remember" => Illuminate\\Support\\Facades\\Auth::guard("web")->viaRemember()]); $kernel->terminate($request, $response);';
    $process = null;
    $initiating = Str::random(40);

    try {
        DB::commit();
        DB::beginTransaction();
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database'])->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        if (! is_file($signal)) {
            $result = $process->wait();
            throw new RuntimeException(json_encode([
                'exit' => $result->exitCode(),
                'output' => $result->output(),
                'error' => $result->errorOutput(),
            ], JSON_PRETTY_PRINT));
        }

        expect(is_file($signal))->toBeTrue();
        galVersionSession($user, $initiating, ['user_id' => $user->id, 'version' => 0]);
        app(UnlinkGoogleIdentity::class)->handle($user, 'password', 0, $initiating);
        DB::commit();
        file_put_contents($go, 'go');

        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        $outcome = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        expect($outcome['status'])->toBe(302);

        if ($method === 'manual') {
            expect($outcome['check'])->toBeTrue()
                ->and($outcome['remember'])->toBeFalse();
        } else {
            // The old recaller authenticated, but the epoch guard rejected the
            // stale proof in the same request instead of upgrading it.
            expect($outcome['remember'])->toBeTrue()
                ->and($outcome['check'])->toBeFalse();
        }

        $childSession = file_get_contents($sessionFile);
        galVersionClient($this, $childSession)->assertRedirect(route('login.owner'));
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();

        foreach ([$signal, $go, $sessionFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        DB::beginTransaction();
    }
})->with(['manual login' => ['manual'], 'remember restoration' => ['remember']]);

function galGoogleProviderBindingCode(string $subject, string $email): string
{
    $tokenResponse = var_export(json_encode(['access_token' => 'test-token'], JSON_THROW_ON_ERROR), true);
    $userResponse = var_export(json_encode(['sub' => $subject, 'email' => $email, 'email_verified' => true], JSON_THROW_ON_ERROR), true);

    return 'config(["services.google" => ["client_id" => "test-client", "client_secret" => "test-secret"]]);'
        .'$handler = GuzzleHttp\HandlerStack::create(new GuzzleHttp\Handler\MockHandler([new GuzzleHttp\Psr7\Response(200, [], '.$tokenResponse.'), new GuzzleHttp\Psr7\Response(200, [], '.$userResponse.')]));'
        .'$client = new GuzzleHttp\Client(["handler" => $handler, "connect_timeout" => 5, "timeout" => 10, "allow_redirects" => false]);'
        .'$app->instance(Laravel\Socialite\Contracts\Factory::class, new class($client) implements Laravel\Socialite\Contracts\Factory { public function __construct(private GuzzleHttp\Client $client) {} public function driver($driver = null) { return (new Laravel\Socialite\Two\GoogleProvider(request(), "test-client", "test-secret", route("auth.google.callback")))->setHttpClient($this->client); } });';
}

function galGuestLoginSession(string $id, string $state): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => null,
        'payload' => base64_encode(json_encode([
            '_token' => Str::random(40),
            'google_auth_intent' => 'login',
            'state' => $state,
        ], JSON_THROW_ON_ERROR)),
        'last_activity' => time(),
    ]);
}

test('a normal Google login paused after proof cannot acquire the epoch committed by a concurrent Unlink', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $subject = $user->authenticationIdentities()->sole()->provider_user_id;
    $state = 'normal-login-state-'.Str::random(12);
    $guestSession = Str::random(40);
    galGuestLoginSession($guestSession, $state);
    $parentSession = Str::random(40);
    galVersionSession($user, $parentSession, ['user_id' => $user->id, 'version' => 0]);
    $signal = tempnam(sys_get_temp_dir(), 'gal-google-race-');
    $go = tempnam(sys_get_temp_dir(), 'gal-google-go-');
    $sessionFile = tempnam(sys_get_temp_dir(), 'gal-google-result-');
    unlink($signal);
    unlink($go);
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'\\Tests\\Support\\TestingDatabaseGuard::assertApproved($app);'
        .'config(["session.driver" => "database", "cache.default" => "database", "mail.default" => "array"]);'
        .galGoogleProviderBindingCode($subject, $user->email)
        .'$app->bind(App\\Listeners\\RecordAuthenticatedSessionVersion::class, function () { return new class('.var_export($signal, true).', '.var_export($go, true).') extends App\\Listeners\\RecordAuthenticatedSessionVersion { public function __construct(private string $signalPath, private string $goPath) {} public function handle(Illuminate\\Auth\\Events\\Login $event): void { file_put_contents($this->signalPath, "ready"); $deadline = microtime(true) + 10; while (! is_file($this->goPath) && microtime(true) < $deadline) { usleep(10000); } parent::handle($event); } }; });'
        .'$cookieName = config("session.cookie"); $cookie = encrypt(Illuminate\\Cookie\\CookieValuePrefix::create($cookieName, app("encrypter")->getKey()).'.var_export($guestSession, true).', false);'
        .'$request = Illuminate\\Http\\Request::create("/auth/google/callback?state=".urlencode('.var_export($state, true).')."&code=code", "GET", [], [$cookieName => $cookie]);'
        .'$response = $kernel->handle($request); file_put_contents('.var_export($sessionFile, true).', app("session")->driver()->getId()); echo $response->getStatusCode(); $kernel->terminate($request, $response);';
    $process = null;

    try {
        DB::commit();
        DB::beginTransaction();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'MAIL_MAILER' => 'array'])->timeout(30)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        if (! is_file($signal)) {
            $result = $process->wait();
            throw new RuntimeException(json_encode(['exit' => $result->exitCode(), 'output' => $result->output(), 'error' => $result->errorOutput()], JSON_PRETTY_PRINT));
        }

        galVersionClient($this, $parentSession, 'security.google.unlink', 'post', ['current_password' => 'password'])
            ->assertRedirect(route('security.edit'));
        $freshParentSession = app('session')->driver()->getId();
        $rememberAfterUnlink = $user->fresh()->remember_token;
        expect($user->fresh()->auth_session_version)->toBe(1);
        DB::commit();
        file_put_contents($go, 'go');

        $result = $process->wait();
        expect($result->exitCode())->toBe(0);

        $childSession = file_get_contents($sessionFile);
        galVersionClient($this, $childSession)->assertRedirect(route('login.owner'));
        galVersionClient($this, $freshParentSession)->assertOk();

        expect($user->fresh()->auth_session_version)->toBe(1)
            ->and($user->fresh()->remember_token)->toBe($rememberAfterUnlink)
            ->and($user->authenticationIdentities()->count())->toBe(0)
            ->and(User::query()->count())->toBe(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        DB::table('sessions')->where('user_id', $user->id)->orWhereIn('id', [$guestSession, $parentSession])->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();

        foreach ([$signal, $go, $sessionFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        DB::beginTransaction();
    }
});

test('a stale normal Google candidate cannot register when Unlink commits before the locked re-read', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $subject = $user->authenticationIdentities()->sole()->provider_user_id;
    $state = 'normal-stale-state-'.Str::random(12);
    $guestSession = Str::random(40);
    galGuestLoginSession($guestSession, $state);
    $parentSession = Str::random(40);
    galVersionSession($user, $parentSession, ['user_id' => $user->id, 'version' => 0]);
    $signal = tempnam(sys_get_temp_dir(), 'gal-stale-race-');
    $go = tempnam(sys_get_temp_dir(), 'gal-stale-go-');
    $sessionFile = tempnam(sys_get_temp_dir(), 'gal-stale-result-');
    unlink($signal);
    unlink($go);
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $kernel->bootstrap();'
        .'\\Tests\\Support\\TestingDatabaseGuard::assertApproved($app);'
        .'config(["session.driver" => "database", "cache.default" => "database", "mail.default" => "array"]);'
        .galGoogleProviderBindingCode($subject, $user->email)
        .'$signaled = false; Illuminate\\Support\\Facades\\DB::connection()->beforeExecuting(function ($sql) use (&$signaled) { if (! $signaled && str_contains($sql, "users") && str_contains(strtolower($sql), "for update")) { $signaled = true; file_put_contents('.var_export($signal, true).', "ready"); $deadline = microtime(true) + 10; while (! is_file('.var_export($go, true).') && microtime(true) < $deadline) { usleep(10000); } } });'
        .'$cookieName = config("session.cookie"); $cookie = encrypt(Illuminate\\Cookie\\CookieValuePrefix::create($cookieName, app("encrypter")->getKey()).'.var_export($guestSession, true).', false);'
        .'$request = Illuminate\\Http\\Request::create("/auth/google/callback?state=".urlencode('.var_export($state, true).')."&code=code", "GET", [], [$cookieName => $cookie]);'
        .'$response = $kernel->handle($request); file_put_contents('.var_export($sessionFile, true).', json_encode(["status" => $response->getStatusCode(), "errors" => $request->session()->get("errors"), "user" => $request->user()?->id])); $kernel->terminate($request, $response);';
    $process = null;
    $freshUser = null;

    try {
        DB::commit();
        DB::beginTransaction();
        $process = Process::path(base_path())->env(['SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'MAIL_MAILER' => 'array'])->timeout(30)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;

        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }

        if (! is_file($signal)) {
            $result = $process->wait();
            throw new RuntimeException(json_encode(['exit' => $result->exitCode(), 'output' => $result->output(), 'error' => $result->errorOutput()], JSON_PRETTY_PRINT));
        }

        galVersionClient($this, $parentSession, 'security.google.unlink', 'post', ['current_password' => 'password'])
            ->assertRedirect(route('security.edit'));
        expect($user->fresh()->auth_session_version)->toBe(1);
        DB::commit();
        file_put_contents($go, 'go');

        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        $outcome = json_decode(file_get_contents($sessionFile), true, 512, JSON_THROW_ON_ERROR);

        expect($outcome['user'])->toBeNull()
            ->and(User::query()->count())->toBe(1)
            ->and(UserAuthenticationIdentity::query()->count())->toBe(0);

        $freshUser = app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
            'id' => $subject,
            'email' => 'fresh.after.stale@example.com',
            'email_verified' => true,
        ]));
        expect($freshUser->id)->not->toBe($user->id);

        expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake([
            'id' => $subject.'-second',
            'email' => $user->email,
            'email_verified' => true,
        ])))->toThrow(ValidationException::class);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($process !== null && $process->running()) {
            $process->stop();
        }

        $userIds = array_values(array_filter([$user->id, $freshUser?->id]));
        DB::table('sessions')->whereIn('user_id', $userIds)->orWhereIn('id', [$guestSession, $parentSession])->delete();
        UserAuthenticationIdentity::query()->whereIn('user_id', $userIds)->delete();
        User::query()->whereIn('id', $userIds)->delete();

        foreach ([$signal, $go, $sessionFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        DB::beginTransaction();
    }
});
