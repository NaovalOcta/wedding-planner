<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Actions\Auth\ReactivateAccount;
use App\Actions\Auth\ResolveGoogleUser;
use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;

test('automatic deletion retains active missing-timestamp and unexpired accounts', function (): void {
    $this->freezeSecond();
    $active = User::factory()->create();
    $invalid = User::factory()->deactivatedAt()->create(['deactivated_at' => null]);
    $before = User::factory()->deactivatedAt(now()->subDays(30)->addSecond())->create();
    $boundary = User::factory()->deactivatedAt(now()->subDays(30))->create();
    $expired = User::factory()->deactivatedAt(now()->subDays(30)->subSecond())->create();

    $this->artisan('accounts:delete-expired')->assertSuccessful();

    foreach ([$active, $invalid, $before, $boundary] as $account) {
        $this->assertModelExists($account);
    }
    expect($boundary->fresh()->mayReactivate())->toBeTrue();
    $this->assertModelMissing($expired);
});

test('second precision discovery safely defers a subsecond expired deadline', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-11 12:00:00.500000', 'UTC'));
    $account = User::factory()->deactivatedAt(now('UTC')->subDays(30)->startOfSecond())->create();

    expect($account->fresh()->isEligibleForPermanentDeletion())->toBeTrue();
    $this->artisan('accounts:delete-expired')->expectsOutput('Processed: 0; deleted: 0; skipped: 0; failed: 0.')->assertSuccessful();
    $this->assertModelExists($account);

    $this->travel(1)->seconds();
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->assertModelMissing($account);
});

test('trusted deletion skips missing active renewed and mismatched candidates', function (string $state): void {
    $this->freezeSecond();
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $captured = $account->getRawOriginal('deactivated_at');

    match ($state) {
        'missing' => $account->delete(),
        'active' => $account->forceFill(['account_status' => AccountStatus::Active, 'deactivated_at' => null])->save(),
        'renewed' => $account->forceFill(['deactivated_at' => now()->subDays(31)->subSecond()])->save(),
        'within window' => $account->forceFill(['deactivated_at' => now()])->save(),
        'invalid' => $account->forceFill(['deactivated_at' => null])->save(),
    };

    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($account->id, $captured))->toBeFalse();
    if ($state !== 'missing') {
        $this->assertModelExists($account);
    }
})->with(['missing', 'active', 'renewed', 'within window', 'invalid']);

test('reactivation and a renewed deactivation invalidate an earlier candidate', function (): void {
    $this->freezeSecond();
    $account = User::factory()->deactivatedAt(now()->subDays(29))->create();
    $captured = $account->getRawOriginal('deactivated_at');
    app(ReactivateAccount::class)->handle($account);
    $this->travel(32)->days();

    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($account->id, $captured))->toBeFalse();
    $account->refresh()->forceFill(['account_status' => AccountStatus::Deactivated, 'deactivated_at' => now()->subDays(31)])->save();
    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($account->id, $captured))->toBeFalse();
    $this->assertModelExists($account);
});

test('automatic deletion is idempotent and preserves collaborators and foreign Weddings', function (): void {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $owned = Wedding::factory()->create(['deleted_at' => now()]);
    $foreign = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($target, 'user')->for($owned)->create();
    WeddingMember::factory()->for($collaborator, 'user')->for($owned)->create();
    WeddingMember::factory()->owner()->for($collaborator, 'user')->for($foreign)->create();
    WeddingMember::factory()->for($target, 'user')->for($foreign)->create();
    $captured = $target->getRawOriginal('deactivated_at');

    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($target->id, $captured))->toBeTrue();
    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($target->id, $captured))->toBeFalse();
    $this->assertModelMissing($target);
    $this->assertDatabaseMissing('weddings', ['id' => $owned->id]);
    $this->assertModelExists($collaborator);
    $this->assertModelExists($foreign);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $collaborator->id, 'wedding_id' => $foreign->id]);
    $this->assertDatabaseMissing('wedding_members', ['user_id' => $target->id]);
});

test('failed candidates cannot starve later candidates across bounded command runs', function (): void {
    $failed = User::factory()->count(100)->deactivatedAt(now()->subDays(31))->create();
    $later = User::factory()->count(5)->deactivatedAt(now()->subDays(31))->create();
    $failedIds = $failed->modelKeys();
    User::deleting(static fn (User $user): bool => ! in_array($user->id, $failedIds, true));
    Log::spy();

    $this->artisan('accounts:delete-expired')->assertFailed();
    $this->assertDatabaseCount('users', 105);
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    foreach ($later as $account) {
        $this->assertModelMissing($account);
    }
    $this->assertDatabaseCount('users', 100);
    $this->artisan('accounts:delete-expired')->assertFailed();
    Log::shouldHaveReceived('warning')->with('Automatic account deletion failed.', Mockery::on(
        fn (array $context): bool => array_keys($context) === ['account_id', 'reason'] && $context['reason'] === 'processing_failure',
    ));
});

test('new arrivals do not extend an unfinished candidate sweep', function (): void {
    $failed = User::factory()->count(101)->deactivatedAt(now()->subDays(31))->create();
    User::deleting(static fn (): false => false);
    Log::spy();
    $this->artisan('accounts:delete-expired')->assertFailed();
    $new = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $this->artisan('accounts:delete-expired')->expectsOutput('Processed: 1; deleted: 0; skipped: 0; failed: 1.')->assertFailed();
    $this->assertModelExists($new);
    $this->assertModelExists($failed->last());
});

test('direct command invocations respect the shared database lock', function (): void {
    $target = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $lock = Cache::store('database')->lock('accounts:delete-expired:processing', 3600);
    expect($lock->get())->toBeTrue();
    try {
        $this->artisan('accounts:delete-expired')->expectsOutput('Account deletion is already running.')->assertSuccessful();
        $this->assertModelExists($target);
    } finally {
        $lock->release();
    }
});

test('scheduled deletion runs hourly in UTC with overlap protection', function (): void {
    $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => str_contains((string) $event->command, 'accounts:delete-expired'));
    expect($events)->toHaveCount(1);
    $event = $events->first();
    expect($event->expression)->toBe('0 * * * *');
    expect($event->timezone)->toBe('UTC');
    expect($event->withoutOverlapping)->toBeTrue();
});

test('automatic deletion rolls back required cleanup and preserves records on failure', function (string $failure): void {
    Storage::fake('public');
    Exceptions::fake();
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($account, 'user')->for($owned)->create();
    DB::table('sessions')->insert(['id' => 'automatic-deletion-session', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);
    if ($failure === 'queue unavailable') {
        config(['queue.connections.database.table' => 'unavailable_cleanup_jobs']);
    } elseif ($failure === 'shared photo') {
        User::factory()->create(['profile_photo' => $path]);
    } elseif ($failure === 'unsafe photo') {
        $account->forceFill(['profile_photo' => '../outside.jpg'])->save();
    } elseif ($failure === 'invalid ownership') {
        WeddingMember::factory()->owner()->for(User::factory()->create(), 'user')->for($owned)->create();
    } else {
        User::deleting(static function () use ($failure): bool {
            if ($failure === 'database exception') {
                throw new RuntimeException('Sensitive simulated database failure.');
            }

            return false;
        });
    }

    $this->artisan('accounts:delete-expired')->assertFailed();
    $this->assertModelExists($account);
    $this->assertModelExists($owned);
    $this->assertDatabaseHas('wedding_members', ['user_id' => $account->id, 'wedding_id' => $owned->id]);
    $this->assertDatabaseHas('sessions', ['id' => 'automatic-deletion-session']);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
})->with(['queue unavailable', 'shared photo', 'unsafe photo', 'invalid ownership', 'false deletion', 'database exception']);

test('automatic account deletion durably queues its photo without claiming physical deletion', function (): void {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('b', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->assertModelMissing($account);
    $this->assertDatabaseHas('jobs', ['queue' => 'account-profile-photo-cleanup']);
    Storage::disk('public')->assertExists($path);
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->assertDatabaseCount('jobs', 1);
});

test('existing accounts reserve their registration email throughout retention and reactivation', function (string $state): void {
    $account = User::factory()->create(['email' => 'reserved@example.com']);
    if ($state !== 'active') {
        $account->forceFill(['account_status' => AccountStatus::Deactivated, 'deactivated_at' => now()->subDay()])->save();
    }
    if ($state === 'reactivated') {
        app(ReactivateAccount::class)->handle($account);
    }
    $this->post(route('register.store'), ['name' => 'Replacement', 'email' => $account->email, 'phone_number' => '08123456789', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrors('email');
    $this->assertDatabaseCount('users', 1);
})->with(['active', 'deactivated', 'reactivated']);

test('an email released by automatic deletion is available for registration', function (): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create(['email' => 'released@example.com']);
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->post(route('register.store'), ['name' => 'New Account', 'email' => $account->email, 'phone_number' => '08123456789', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasNoErrors();
    $replacement = User::query()->where('email', $account->email)->firstOrFail();
    expect($replacement->id)->not->toBe($account->id);
    $this->assertModelMissing($account);
});

test('retention of another email does not prevent a valid new registration', function (): void {
    $retained = User::factory()->deactivatedAt()->create(['email' => 'retained@example.com']);
    $this->post(route('register.store'), ['name' => 'New Account', 'email' => 'different@example.com', 'phone_number' => '08123456789', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasNoErrors();
    $this->assertModelExists($retained);
    $this->assertDatabaseHas('users', ['email' => 'different@example.com', 'account_status' => 'active']);
});

test('a session for an automatically deleted account cannot open the manual fallback', function (): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $loginKey = $this->app['auth']->guard('web')->getName();
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->app['auth']->forgetGuards();
    $this->withSession([$loginKey => $account->id])->get(route('account.permanent-deletion.show'))->assertRedirect(route('login.owner'));
    $this->assertGuest();
});

test('Google resolves retained identities without replacement and permits a new identity only after deletion', function (): void {
    $account = User::factory()->googleOnly()->deactivatedAt(now()->subDays(31))->create();
    $identity = $account->authenticationIdentities()->firstOrFail();
    $provider = GoogleUser::fake(['id' => $identity->provider_user_id, 'email' => $account->email, 'email_verified' => true]);
    expect(app(ResolveGoogleUser::class)->handle($provider)->id)->toBe($account->id);
    expect(app(ResolveGoogleUser::class)->handle($provider)->account_status)->toBe(AccountStatus::Deactivated);
    expect(fn () => app(ResolveGoogleUser::class)->handle(GoogleUser::fake(['id' => 'unlinked-new-subject', 'email' => $account->email, 'email_verified' => true])))->toThrow(ValidationException::class);
    $this->artisan('accounts:delete-expired')->assertSuccessful();
    $this->assertModelMissing($identity);
    $new = app(ResolveGoogleUser::class)->handle($provider);
    expect($new->id)->not->toBe($account->id);
    expect($new->account_status)->toBe(AccountStatus::Active);
});

test('a database cursor failure prevents deletion and produces sanitized operational feedback', function (): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    config(['cache.stores.database.table' => 'unavailable_deletion_cache']);
    Log::spy();
    $this->artisan('accounts:delete-expired')
        ->expectsOutput('Account deletion processing could not be completed. Check application monitoring.')->assertFailed();
    $this->assertModelExists($account);
    Log::shouldHaveReceived('error')->once()->with('Automatic account deletion processing unavailable.', ['reason' => 'coordination_or_discovery_failure']);
});

test('malformed internal candidate timestamps cannot authorize deletion', function (string $timestamp): void {
    $account = User::factory()->deactivatedAt(now()->subDays(31))->create();
    expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($account->id, $timestamp))->toBeFalse();
    $this->assertModelExists($account);
})->with(['not-a-date', '0000-00-00 00:00:00', '2026-02-31 00:00:00']);

test('a waiting lifecycle operation sees the committed winner under the User row lock', function (bool $reactivationWins): void {
    $this->freezeSecond();
    $account = User::factory()->deactivatedAt(now()->subDays($reactivationWins ? 29 : 31))->create();
    $captured = $account->getRawOriginal('deactivated_at');
    $signal = tempnam(sys_get_temp_dir(), 'account-lifecycle-barrier-');
    unlink($signal);
    $childCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
        .'if (!$app->environment("testing") || config("database.default") !== "mysql" || Illuminate\\Support\\Facades\\DB::selectOne("SELECT DATABASE() AS db")->db !== "wedding_planner_testing") { exit(90); }'
        .'Illuminate\\Support\\Carbon::setTestNow('.var_export(now()->addDays(2)->toIso8601String(), true).');'
        .'$target = App\\Models\\User::findOrFail('.$account->id.');'
        .'Illuminate\\Support\\Facades\\DB::connection()->beforeExecuting(function ($sql) { if (str_contains(strtolower($sql), "for update") && str_contains($sql, "users")) { file_put_contents('.var_export($signal, true).', "ready"); } });';
    $childCode .= $reactivationWins
        ? 'echo app(App\\Actions\\Auth\\PermanentlyDeleteAccount::class)->handleAutomatically('.$account->id.', '.var_export($captured, true).') ? "deleted" : "skipped";'
        : 'try { app(App\\Actions\\Auth\\ReactivateAccount::class)->handle($target); echo "reactivated"; } catch (Illuminate\\Database\\Eloquent\\ModelNotFoundException) { echo "missing"; }';
    $process = null;

    try {
        DB::commit();
        DB::beginTransaction();
        User::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
        $process = Process::path(base_path())->env(['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'])
            ->timeout(20)->start([PHP_BINARY, '-r', $childCode]);
        $waitUntil = microtime(true) + 10;
        while (! is_file($signal) && $process->running() && microtime(true) < $waitUntil) {
            usleep(10000);
        }
        expect(is_file($signal))->toBeTrue();
        expect($process->running())->toBeTrue();
        if ($reactivationWins) {
            app(ReactivateAccount::class)->handle($account);
        } else {
            expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($account->id, $captured))->toBeTrue();
        }
        DB::commit();
        $result = $process->wait();
        expect($result->exitCode())->toBe(0);
        expect(trim($result->output()))->toBe($reactivationWins ? 'skipped' : 'missing');
        if ($reactivationWins) {
            expect($account->fresh()->account_status)->toBe(AccountStatus::Active);
        } else {
            $this->assertModelMissing($account);
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($process !== null && $process->running()) {
            $process->stop();
        }
        User::query()->whereKey($account->id)->delete();
        if (is_file($signal)) {
            unlink($signal);
        }
        DB::beginTransaction();
    }
})->with(['reactivation commits first' => [true], 'deletion commits first' => [false]]);

test('automatic deletion removes the complete owned aggregate and preserves the complete foreign aggregate', function (): void {
    $target = User::factory()->withGoogleIdentity()->deactivatedAt(now()->subDays(31))->create();
    $collaborator = User::factory()->create();
    $owned = Wedding::factory()->create();
    $foreign = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($target, 'user')->for($owned)->create();
    WeddingMember::factory()->for($collaborator, 'user')->for($owned)->create();
    WeddingMember::factory()->owner()->for($collaborator, 'user')->for($foreign)->create();
    WeddingMember::factory()->for($target, 'user')->for($foreign)->create();
    $categoryId = DB::table('budget_categories')->insertGetId(['name' => 'Shared category']);
    $aggregates = [];
    foreach ([$owned, $foreign] as $wedding) {
        $records = [];
        $records['checklists'] = DB::table('checklists')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Checklist', 'description' => 'Fixture']);
        $records['events'] = DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => 'Event', 'status' => 'planned']);
        $records['tasks'] = DB::table('tasks')->insertGetId(['wedding_id' => $wedding->id, 'checklist_id' => $records['checklists'], 'event_id' => $records['events'], 'title' => 'Task', 'due_date' => now()->toDateString(), 'status' => 'pending', 'priority' => 'normal']);
        $records['budgets'] = DB::table('budgets')->insertGetId(['wedding_id' => $wedding->id, 'budget_category_id' => $categoryId, 'estimated_amount' => 1000, 'currency' => 'IDR', 'name' => 'Budget']);
        $records['expenses'] = DB::table('expenses')->insertGetId(['budget_id' => $records['budgets'], 'description' => 'Expense', 'vendor_name' => 'Fixture Vendor', 'amount' => 500, 'expense_date' => now()->toDateString(), 'payment_status' => 'paid']);
        $records['guests'] = DB::table('guests')->insertGetId(['wedding_id' => $wedding->id, 'name' => 'Guest', 'created_at' => now()]);
        $records['rsvps'] = DB::table('rsvps')->insertGetId(['guest_id' => $records['guests'], 'attendance_status' => 'attending', 'change_count' => 0, 'responded_at' => now()]);
        $records['rundown_items'] = DB::table('rundown_items')->insertGetId(['event_id' => $records['events'], 'activity_name' => 'Activity', 'start_at' => now(), 'end_at' => now()->addHour()]);
        $records['wedding_vendors'] = DB::table('wedding_vendors')->insertGetId(['wedding_id' => $wedding->id, 'budget_category_id' => $categoryId, 'vendor_name' => 'Vendor', 'contact_person' => 'Contact', 'phone_number' => '08123', 'email' => 'vendor@example.com', 'agreed_price' => 1000, 'booking_status' => 'booked', 'payment_status' => 'paid']);
        $records['recurrence_groups'] = DB::table('recurrence_groups')->insertGetId(['wedding_id' => $wedding->id, 'anchor_date' => '2027-01-15', 'recurrence_interval' => 1, 'recurrence_unit' => 'day', 'recurrence_count' => 2]);
        $records['appointments'] = DB::table('appointments')->insertGetId(['wedding_id' => $wedding->id, 'wedding_vendor_id' => $records['wedding_vendors'], 'title' => 'Appointment', 'recurrence_group_id' => $records['recurrence_groups'], 'recurrence_sequence' => 1, 'appointment_date' => '2027-01-15', 'start_time' => '10:00:00', 'duration' => 60, 'location' => 'Venue']);
        $records['notifications'] = DB::table('notifications')->insertGetId(['user_id' => $collaborator->id, 'wedding_id' => $wedding->id, 'type' => 'fixture', 'title' => 'Notice', 'message' => 'Fixture', 'read_status' => 'unread', 'source_type' => 'fixture', 'source_id' => 'fixture', 'action_url' => '/', 'created_at' => now()]);
        $records['wedding_invitations'] = DB::table('wedding_invitations')->insertGetId(['wedding_id' => $wedding->id, 'invited_by_user_id' => $collaborator->id, 'invited_user_id' => $collaborator->id, 'code_hash' => hash('sha256', (string) $wedding->id), 'expires_at' => now()->addDay()]);
        DB::table('event_guest')->insert(['event_id' => $records['events'], 'guest_id' => $records['guests']]);
        $aggregates[$wedding->id] = $records;
    }
    DB::table('password_reset_tokens')->insert(['email' => $target->email, 'token' => 'disposable-fixture', 'created_at' => now()]);
    DB::table('sessions')->insert(['id' => 'aggregate-target-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('sessions')->insert(['id' => 'aggregate-collaborator-session', 'user_id' => $collaborator->id, 'payload' => '', 'last_activity' => time()]);

    $this->artisan('accounts:delete-expired')->assertSuccessful();
    foreach ($aggregates[$owned->id] as $table => $id) {
        $this->assertDatabaseMissing($table, ['id' => $id]);
    }
    foreach ($aggregates[$foreign->id] as $table => $id) {
        $this->assertDatabaseHas($table, ['id' => $id]);
    }
    $this->assertDatabaseMissing('event_guest', ['event_id' => $aggregates[$owned->id]['events']]);
    $this->assertDatabaseHas('event_guest', ['event_id' => $aggregates[$foreign->id]['events']]);
    $this->assertDatabaseHas('budget_categories', ['id' => $categoryId]);
    $this->assertDatabaseMissing('user_authentication_identities', ['user_id' => $target->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $target->email]);
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('sessions', ['id' => 'aggregate-collaborator-session']);
    $this->assertModelExists($collaborator);
});
