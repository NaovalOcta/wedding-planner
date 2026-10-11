<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

test('deactivation rejects a validated credential superseded while waiting for the account lock', function (bool $reset): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'unrelated-deactivation-session', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()]);
    $token = $reset ? Password::createToken($user) : null;
    $signal = tempnam(sys_get_temp_dir(), 'deactivation-validated-');
    unlink($signal);
    $childCode = strtr(<<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'wedding_planner_testing' || !empty(config('database.connections.mysql.url')) || Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== 'wedding_planner_testing' || storage_path() !== STORAGE_PATH) { exit(90); }
$user = App\Models\User::findOrFail(ACCOUNT_ID);
$request = App\Http\Requests\Settings\DeactivateAccountRequest::create('/settings/account/deactivate', 'POST', ['password' => 'password']);
$request->setContainer($app);
$request->setRedirector($app->make('redirect'));
$request->setUserResolver(fn () => $user);
$session = $app->make('session')->driver();
$session->start();
$session->put('sentinel', 'preserved');
$request->setLaravelSession($session);
$request->validateResolved();
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function ($sql) { if (str_contains(strtolower($sql), 'for update') && str_contains($sql, 'users')) { file_put_contents(SIGNAL_PATH, 'validated'); } });
try {
    $app->make(App\Http\Controllers\Settings\AccountDeactivationController::class)->store($request, $app->make(App\Actions\Auth\DeactivateAccount::class));
    echo 'deactivated';
} catch (Illuminate\Validation\ValidationException $exception) {
    echo isset($exception->errors()['account']) && $session->get('sentinel') === 'preserved' ? 'rejected-preserved' : 'invalid-rejection';
}
PHP, ['ACCOUNT_ID' => (string) $user->id, 'SIGNAL_PATH' => var_export($signal, true), 'STORAGE_PATH' => var_export(storage_path(), true)]);
    $process = null;

    try {
        DB::commit();
        DB::beginTransaction();
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env([
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'LARAVEL_STORAGE_PATH' => storage_path(), 'APP_CONFIG_CACHE' => app()->getCachedConfigPath(),
        ])->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $deadline = microtime(true) + 10;
        while (! is_file($signal) && $process->running() && microtime(true) < $deadline) {
            usleep(10000);
        }
        expect(is_file($signal))->toBeTrue();
        expect($process->running())->toBeTrue();
        if ($reset) {
            $this->post(route('password.update'), ['email' => $user->email, 'token' => $token, 'password' => 'replacement-password', 'password_confirmation' => 'replacement-password'])
                ->assertSessionHasNoErrors()->assertRedirect(route('login'));
        } else {
            $this->actingAs($user)->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'replacement-password', 'password_confirmation' => 'replacement-password'])
                ->assertSessionHasNoErrors()->assertRedirect(route('login'));
        }
        DB::commit();
        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        expect(trim($result->output()))->toBe('rejected-preserved');
        expect(Hash::check('replacement-password', $user->fresh()->password))->toBeTrue();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'account_status' => 'active', 'deactivated_at' => null]);
        $this->assertDatabaseHas('sessions', ['id' => 'unrelated-deactivation-session', 'user_id' => $other->id]);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($process !== null && $process->running()) {
            $process->stop();
        }
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('sessions')->where('id', 'unrelated-deactivation-session')->delete();
        User::query()->whereKey([$user->id, $other->id])->delete();
        if (is_file($signal)) {
            unlink($signal);
        }
        DB::beginTransaction();
    }
})->with(['password change' => [false], 'native password reset' => [true]]);

test('deactivated accounts are redirected from normal access and can reactivate through the boundary', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(29))->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('account.reactivate.show'));
    $this->actingAs($user)->post(route('account.reactivate.store'))->assertRedirect(route('dashboard'));

    expect($user->fresh()->account_status->value)->toBe('active');
    expect($user->fresh()->deactivated_at)->toBeNull();
});

test('an account becomes eligible only strictly after the reactivation deadline', function () {
    $this->freezeTime();

    expect(User::factory()->deactivatedAt(now()->subDays(30)->addSecond())->create()->isEligibleForPermanentDeletion())->toBeFalse();
    expect(User::factory()->deactivatedAt(now()->subDays(30)->subSecond())->create()->isEligibleForPermanentDeletion())->toBeTrue();
});

test('reactivation screen resolves the actual local and Google account props', function (bool $google, bool $expired) {
    $user = ($google ? User::factory()->googleOnly() : User::factory())
        ->deactivatedAt($expired ? now()->subDays(31) : now()->subDay())->create();
    $this->actingAs($user)->get(route('account.reactivate.show'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/reactivate-account')->where('canReactivate', ! $expired)
        ->where('canPermanentlyDelete', $expired)->where('requiresGoogleReauthentication', $google)->where('status', null)
        ->where('reactivationDeadline', $user->fresh()->reactivationDeadline()->toIso8601String()));
})->with(['local' => [false], 'Google-only' => [true]])->with(['within window' => [false], 'expired' => [true]]);

test('expired account reactivation returns the existing error without changing state', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $this->actingAs($user)->from(route('account.reactivate.show'))->followingRedirects()->post(route('account.reactivate.store'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/reactivate-account')
            ->where('errors.account', 'This account can no longer be reactivated.')->where('canReactivate', false));
    expect($user->fresh()->account_status->value)->toBe('deactivated');
});

test('the active Google confirmation boundary does not deactivate the account', function (): void {
    $user = User::factory()->googleOnly()->create();

    $this->actingAs($user)->withSession(['google_sensitive_confirmation_user_id' => $user->id])
        ->get(route('account.reactivate.show'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/reactivate-account')->where('canReactivate', false)
        ->where('canPermanentlyDelete', false)->where('auth.user.account_status', 'active'))
        ->assertSessionHas('google_sensitive_confirmation_user_id', $user->id);

    $this->assertDatabaseHas('users', ['id' => $user->id, 'account_status' => 'active', 'deactivated_at' => null]);
});

test('permanent deletion entry renders only strictly after the reactivation deadline', function (int $seconds, bool $eligible): void {
    $this->freezeSecond();
    $user = User::factory()->deactivatedAt(now()->subDays(30)->addSeconds($seconds))->create();
    $response = $this->actingAs($user)->get(route('account.permanent-deletion.show'));

    if ($eligible) {
        $response->assertInertia(fn (Assert $page) => $page->component('auth/permanent-account-deletion')
            ->where('requiresGoogleReauthentication', false));
    } else {
        $response->assertForbidden();
    }

    $this->assertModelExists($user);
})->with(['before deadline' => [1, false], 'exact deadline' => [0, false], 'after deadline' => [-1, true]]);

test('failed deactivation persistence preserves the account session and entry context', function (bool $throws): void {
    $user = User::factory()->create();
    $entry = ['entry' => 'member', 'user_id' => $user->id];
    Exceptions::fake();
    User::saving(static function (User $account) use ($user, $throws): bool {
        if ($account->id === $user->id && $account->isDirty('account_status')) {
            if ($throws) {
                throw new RuntimeException('Forced deactivation persistence exception.');
            }

            return false;
        }

        return true;
    });

    $response = $this->actingAs($user)->withSession([
        'authentication_entry.pending' => $entry,
        'session_sentinel' => 'preserved',
    ])->post(route('account.deactivate'), ['password' => 'password']);

    $this->assertDatabaseHas('users', ['id' => $user->id, 'account_status' => 'active', 'deactivated_at' => null]);
    $response->assertInternalServerError()
        ->assertSessionHas('authentication_entry.pending', $entry)
        ->assertSessionHas('session_sentinel', 'preserved')
        ->assertSessionMissing('status');
    $this->assertAuthenticatedAs($user);
    Exceptions::assertReported(RuntimeException::class);
})->with(['save returns false' => false, 'save throws' => true]);

test('failed reactivation persistence does not rotate the session or promote entry context', function (bool $throws): void {
    $user = User::factory()->deactivatedAt(now()->subDay())->create();
    $deactivatedAt = $user->deactivated_at;
    $entry = ['entry' => 'member', 'user_id' => $user->id];
    Exceptions::fake();
    User::saving(static function (User $account) use ($user, $throws): bool {
        if ($account->id === $user->id && $account->isDirty('account_status')) {
            if ($throws) {
                throw new RuntimeException('Forced reactivation persistence exception.');
            }

            return false;
        }

        return true;
    });
    $this->actingAs($user)->withSession([
        'authentication_entry.pending' => $entry,
        'session_sentinel' => 'preserved',
    ]);
    $sessionId = app('session')->driver()->getId();
    $this->withCookie(config('session.cookie'), $sessionId);

    $response = $this->post(route('account.reactivate.store'));

    $this->assertDatabaseHas('users', ['id' => $user->id, 'account_status' => 'deactivated', 'deactivated_at' => $deactivatedAt]);
    $response->assertInternalServerError()
        ->assertSessionHas('authentication_entry.pending', $entry)
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertSessionHas('session_sentinel', 'preserved')
        ->assertSessionMissing('status');
    expect(app('session')->driver()->getId())->toBe($sessionId);
    $this->assertAuthenticatedAs($user);
    Exceptions::assertReported(RuntimeException::class);
})->with(['save returns false' => false, 'save throws' => true]);
