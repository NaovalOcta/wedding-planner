<?php

use App\Actions\Auth\RefreshAuthenticatedSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite as SocialiteFacade;
use Tests\TestCase;

beforeEach(function () {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
    $this->withCookie(config('session.cookie'), app('session')->driver()->getId());
    Mail::fake();
});

function galResetHttpState(TestCase $test, ?string $sessionId = null): void
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
    app('redirect')->setSession(app('session')->driver());

    if ($sessionId !== null) {
        $test->withCookie(config('session.cookie'), $sessionId);
    }
}

function galPostCommitGoogleProvider(): void
{
    $provider = Mockery::mock();
    $provider->shouldReceive('with')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturnUsing(function () {
        request()->session()->put('state', 'post-commit-state');

        return redirect('https://accounts.google.com/');
    });
    $provider->shouldReceive('user')->andReturnUsing(function () {
        request()->session()->pull('state');

        return Laravel\Socialite\Two\User::fake([
            'id' => 'post-commit-subject',
            'email' => 'post.commit@example.com',
            'email_verified' => true,
        ]);
    });
    SocialiteFacade::shouldReceive('driver')->with('google')->andReturn($provider);
}

function galSeedSiblingSession(User $user): string
{
    $id = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
    ]);

    return $id;
}

function galFailSessionRefresh(): void
{
    app()->instance(RefreshAuthenticatedSession::class, new class extends RefreshAuthenticatedSession
    {
        public function handle(Request $request, User $user, int $version): void
        {
            throw new RuntimeException('Simulated post-commit session refresh failure.');
        }
    });
}

test('a Link refresh failure after commit keeps the mutation and requires safe reauthentication', function () {
    $user = User::factory()->create();
    $sibling = galSeedSiblingSession($user);
    $oldRemember = $user->remember_token;
    galPostCommitGoogleProvider();
    DB::commit();
    $sessionId = app('session')->driver()->getId();

    try {
        $this->actingAs($user)
            ->post(route('security.google.link'), ['current_password' => 'password'])->assertRedirect();
        galFailSessionRefresh();

        $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
            ->assertRedirect(route('login.owner'))
            ->assertSessionHas('status', 'Google account connected. Please sign in again.');

        expect($user->authenticationIdentities()->count())->toBe(1)
            ->and($user->fresh()->auth_session_version)->toBe(1)
            ->and($user->fresh()->remember_token)->not->toBe($oldRemember)
            ->and(DB::table('sessions')->where('id', $sibling)->exists())->toBeFalse();
        Mail::assertSentCount(1);

        galResetHttpState($this, $sessionId);
        $this->get(route('profile.edit'))->assertRedirect(route('login.owner'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('security.edit'))->assertOk();
        expect($user->fresh()->auth_session_version)->toBe(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();
        DB::beginTransaction();
    }
});

test('an Unlink refresh failure after commit keeps the mutation and requires safe reauthentication', function () {
    $user = User::factory()->withGoogleIdentity()->create();
    $sibling = galSeedSiblingSession($user);
    $oldRemember = $user->remember_token;
    DB::commit();
    $sessionId = app('session')->driver()->getId();

    try {
        $this->actingAs($user);
        galFailSessionRefresh();

        $this->post(route('security.google.unlink'), ['current_password' => 'password'])
            ->assertRedirect(route('login.owner'))
            ->assertSessionHas('status', 'Google account disconnected. Please sign in again.');

        expect($user->authenticationIdentities()->count())->toBe(0)
            ->and($user->fresh()->auth_session_version)->toBe(1)
            ->and($user->fresh()->remember_token)->not->toBe($oldRemember)
            ->and(DB::table('sessions')->where('id', $sibling)->exists())->toBeFalse();
        Mail::assertSentCount(1);

        galResetHttpState($this, $sessionId);
        $this->get(route('profile.edit'))->assertRedirect(route('login.owner'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('security.edit'))->assertOk();
        expect($user->fresh()->auth_session_version)->toBe(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();
        DB::beginTransaction();
    }
});

test('a session save failure after commit cannot restore the stale principal or duplicate the notice', function (string $operation) {
    $user = $operation === 'unlink'
        ? User::factory()->withGoogleIdentity()->create()
        : User::factory()->create();
    $sibling = galSeedSiblingSession($user);
    $oldRemember = $user->remember_token;

    if ($operation === 'link') {
        galPostCommitGoogleProvider();
    }

    DB::commit();
    $sessionId = app('session')->driver()->getId();
    $armed = false;
    DB::connection()->beforeExecuting(function (string $sql) use (&$armed): void {
        $sql = strtolower(ltrim($sql));

        if ($armed && (str_starts_with($sql, 'update `sessions`') || str_starts_with($sql, 'insert into `sessions`'))) {
            $armed = false;

            throw new RuntimeException('Simulated session save failure.');
        }
    });

    try {
        if ($operation === 'link') {
            $this->actingAs($user)
                ->post(route('security.google.link'), ['current_password' => 'password'])->assertRedirect();
            $armed = true;
            $this->get(route('auth.google.callback', ['state' => session('state'), 'code' => 'code']))
                ->assertStatus(500);
            expect($user->authenticationIdentities()->count())->toBe(1);
        } else {
            $this->actingAs($user);
            $armed = true;
            $this->post(route('security.google.unlink'), ['current_password' => 'password'])
                ->assertStatus(500);
            expect($user->authenticationIdentities()->count())->toBe(0);
        }

        expect($user->fresh()->auth_session_version)->toBe(1)
            ->and($user->fresh()->remember_token)->not->toBe($oldRemember)
            ->and(DB::table('sessions')->where('id', $sibling)->exists())->toBeFalse();
        Mail::assertSentCount(1);

        galResetHttpState($this, $sessionId);
        $this->get(route('profile.edit'))->assertRedirect(route('login.owner'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('security.edit'))->assertOk();
        expect($user->fresh()->auth_session_version)->toBe(1);
        Mail::assertSentCount(1);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->authenticationIdentities()->delete();
        User::query()->whereKey($user->id)->delete();
        DB::beginTransaction();
    }
})->with(['link', 'unlink']);
