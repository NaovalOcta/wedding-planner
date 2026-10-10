<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Jobs\CleanUpDeletedAccountProfilePhoto;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['queue.connections.database.after_commit' => true]);
});

test('unsafe or shared profile photo rejects permanent deletion and preserves account dependencies session and files', function (string $scenario) {
    Storage::fake('public');
    $path = $scenario === 'shared' ? 'profile-photos/'.str_repeat('a', 40).'.jpg' : match ($scenario) {
        'traversal' => '../unrelated.jpg',
        'url' => 'https://example.com/photo.jpg',
        default => 'profile-photos/malformed.jpg',
    };
    Storage::disk('public')->put('unrelated.jpg', 'unrelated');
    $other = User::factory()->create(['profile_photo' => $scenario === 'shared' ? $path : null]);
    if ($scenario === 'shared') {
        Storage::disk('public')->put($path, 'shared photo');
    }
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($user, 'user')->for($wedding)->create();
    $invitationId = DB::table('wedding_invitations')->insertGetId([
        'wedding_id' => $wedding->id, 'invited_user_id' => $other->id, 'invited_by_user_id' => $user->id,
        'code_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay(),
    ]);
    DB::table('sessions')->insert(['id' => 'preserved-unsafe-photo-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($user)->from(route('account.permanent-deletion.show'))
        ->delete(route('account.permanent-deletion.destroy'), ['password' => 'password', 'confirm_permanent_deletion' => true])
        ->assertRedirect(route('account.permanent-deletion.show'))->assertSessionMissing('status')
        ->assertSessionHasErrors(['account' => "Penghapusan akun belum berhasil\n\nKami belum dapat menyelesaikan penghapusan akun Anda karena terdapat kendala saat memeriksa file foto profil.\n\nAkun dan data Anda belum dihapus. Silakan coba kembali nanti atau hubungi tim dukungan melalui email resmi aplikasi."]);

    $this->assertModelExists($user);
    $this->assertModelExists($other);
    $this->assertModelExists($wedding);
    $this->assertModelExists($membership);
    $this->assertDatabaseHas('wedding_invitations', ['id' => $invitationId]);
    $this->assertDatabaseHas('sessions', ['id' => 'preserved-unsafe-photo-session', 'user_id' => $user->id]);
    $this->assertDatabaseCount('jobs', 0);
    $this->assertAuthenticatedAs($user);
    Storage::disk('public')->assertExists('unrelated.jpg');
    if ($scenario === 'shared') {
        Storage::disk('public')->assertExists($path);
    }
})->with(['shared', 'traversal', 'url', 'malformed']);

test('native worker records unsafe targets as permanent failure without a retry or file deletion', function (string $scenario) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    Storage::disk('public')->put('unrelated.jpg', 'unrelated');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    app(PermanentlyDeleteAccount::class)->handle($user);
    $record = DB::table('jobs')->sole();
    $jobId = $record->id;
    $other = null;
    if ($scenario === 'shared') {
        $other = User::factory()->create(['profile_photo' => $path]);
    } elseif ($scenario === 'replaced') {
        Storage::disk('public')->put($path, 'replacement photo');
    } else {
        DB::table('jobs')->where('id', $record->id)->delete();
        $jobId = Queue::connection('database')->push(new CleanUpDeletedAccountProfilePhoto('../unrelated.jpg', null), '', 'account-profile-photo-cleanup');
    }

    $failedId = null;

    try {
        DB::commit();
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-profile-photo-cleanup', '--once' => true, '--sleep' => 0]);

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('jobs', 0);
        $failed = DB::table('failed_jobs')->where('queue', 'account-profile-photo-cleanup')->sole();
        $failedId = $failed->id;
        expect($failed->exception)->toContain('[unsafe_target]')->not->toContain($path)->not->toContain($user->email);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertExists('unrelated.jpg');
        if ($other !== null) {
            $this->assertModelExists($other);
        }
    } finally {
        DB::table('jobs')->where('id', $jobId)->delete();
        DB::table('failed_jobs')->where('id', $failedId)->delete();
        $other?->delete();
        DB::beginTransaction();
    }
})->with(['shared', 'replaced', 'malformed']);

test('deleted profile photo cleanup removes only the captured file and tolerates duplicate delivery', function () {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    $unrelated = 'profile-photos/'.str_repeat('b', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    Storage::disk('public')->put($unrelated, 'unrelated photo');
    $job = new CleanUpDeletedAccountProfilePhoto($path, CleanUpDeletedAccountProfilePhoto::fingerprint($path));

    $job->handle();
    $job->handle();

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertExists($unrelated);
});

test('cleanup does not delete a file that another account references or has replaced', function (bool $referenced) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $job = new CleanUpDeletedAccountProfilePhoto($path, CleanUpDeletedAccountProfilePhoto::fingerprint($path));

    if ($referenced) {
        User::factory()->create(['profile_photo' => $path]);
    } else {
        Storage::disk('public')->put($path, 'replacement photo');
    }

    expect(fn () => $job->handle())->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists($path);
})->with(['shared file' => [true], 'replaced file' => [false]]);

test('cleanup rejects unsafe file paths without deleting unrelated files', function (string $path) {
    Storage::fake('public');
    Storage::disk('public')->put('unrelated.jpg', 'unrelated');

    expect(fn () => (new CleanUpDeletedAccountProfilePhoto($path, null))->handle())->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists('unrelated.jpg');
})->with(['traversal' => '../unrelated.jpg', 'url' => 'https://example.com/photo.jpg', 'unknown directory' => 'other/photo.jpg']);

test('cleanup of a missing captured file never deletes a later replacement', function () {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    $job = new CleanUpDeletedAccountProfilePhoto($path, CleanUpDeletedAccountProfilePhoto::fingerprint($path));
    $job->handle();
    Storage::disk('public')->put($path, 'later unrelated photo');

    expect(fn () => $job->handle())->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists($path);
});

test('permanent deletion rolls back its account and session when required cleanup enqueue fails', function (bool $missingTable) {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    DB::table('sessions')->insert(['id' => 'preserved-deletion-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    if ($missingTable) {
        config(['queue.connections.database.table' => 'unavailable_cleanup_jobs']);
    } else {
        Event::listen(JobQueueing::class, static function (): void {
            throw new RuntimeException('Simulated enqueue failure.');
        });
    }

    $this->actingAs($user)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password', 'confirm_permanent_deletion' => true,
    ])->assertSessionHasErrors('account');

    $this->assertModelExists($user);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('sessions', ['id' => 'preserved-deletion-session', 'user_id' => $user->id]);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
})->with(['native insert unavailable' => [true], 'queue event exception' => [false]]);

test('a terminal deletion failure removes its already-inserted cleanup job on rollback', function () {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    User::deleting(static fn (): false => false);

    expect(fn () => app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(RuntimeException::class);

    $this->assertModelExists($user);
    $this->assertDatabaseCount('jobs', 0);
    Storage::disk('public')->assertExists($path);
});

test('deletion without a photo needs no cleanup job and returns factual public feedback', function () {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();

    $this->actingAs($user)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password', 'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'))->assertSessionHas('status', 'Your account was permanently deleted.');

    $this->assertModelMissing($user);
    $this->assertDatabaseCount('jobs', 0);
});

test('durable cleanup is invisible before outer commit and a separate native worker deletes the committed target', function () {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $root = Storage::disk('public')->path('');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);
    config(['database.connections.cleanup_observer' => config('database.connections.mysql')]);
    $observer = DB::connection('cleanup_observer');
    expect($observer->selectOne('SELECT DATABASE() AS database_name')->database_name)->toBe('wedding_planner_testing');

    expect(app(PermanentlyDeleteAccount::class)->handle($user))->toBeTrue();
    $record = DB::table('jobs')->sole();
    expect($observer->table('jobs')->count())->toBe(0);
    expect((new DatabaseQueue($observer, 'jobs'))->pop('account-profile-photo-cleanup'))->toBeNull();
    Storage::disk('public')->assertExists($path);
    expect($record->payload)->not->toContain($user->email)->not->toContain($user->password)->not->toContain('App\\Models\\User');

    try {
        DB::commit();
        expect($observer->table('jobs')->where('id', $record->id)->exists())->toBeTrue();
        expect($observer->table('users')->where('id', $user->id)->exists())->toBeFalse();
        $workerCode = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
            .'if (! $app->environment("testing") || Illuminate\\Support\\Facades\\DB::selectOne("SELECT DATABASE() AS db")->db !== "wedding_planner_testing") { exit(90); }'
            .'config(["filesystems.disks.public.root" => '.var_export($root, true).']);'
            .'exit(Illuminate\\Support\\Facades\\Artisan::call("queue:work", ["connection" => "database", "--queue" => "account-profile-photo-cleanup", "--once" => true, "--sleep" => 0]));';
        $result = Process::path(base_path())->timeout(30)->run([PHP_BINARY, '-r', $workerCode]);
        expect($result->exitCode())->toBe(0);
        Storage::disk('public')->assertMissing($path);
        expect($observer->table('jobs')->where('id', $record->id)->exists())->toBeFalse();
    } finally {
        DB::table('jobs')->where('id', $record->id)->delete();
        DB::disconnect('cleanup_observer');
        DB::beginTransaction();
    }
});

test('a real database queue worker schedules bounded retries and records an exhausted cleanup safely', function () {
    $this->freezeTime();
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    $disk = Storage::disk('public');
    $disk->put($path, 'original photo');
    $job = new CleanUpDeletedAccountProfilePhoto($path, CleanUpDeletedAccountProfilePhoto::fingerprint($path));
    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('delete')->times(4)->andReturnFalse();
    Storage::set('public', $failingDisk);
    $jobId = Queue::connection('database')->push($job, '', 'cleanup-retry-test');

    foreach ([30, 120, 300] as $attempt => $delay) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'cleanup-retry-test', '--once' => true, '--sleep' => 0]);
        $record = DB::table('jobs')->where('queue', 'cleanup-retry-test')->sole();
        expect($record->attempts)->toBe($attempt + 1);
        expect($record->available_at)->toBe(now()->timestamp + $delay);
        $this->travel($delay + 1)->seconds();
    }

    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'cleanup-retry-test', '--once' => true, '--sleep' => 0]);

    $this->assertDatabaseMissing('jobs', ['queue' => 'cleanup-retry-test']);
    $failed = DB::table('failed_jobs')->where('queue', 'cleanup-retry-test')->sole();
    expect($failed->exception)->toContain('could not be completed safely')->not->toContain($path);
    $disk->assertExists($path);
});

test('a released cleanup job succeeds on a subsequent native worker attempt', function () {
    $this->freezeTime();
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    $disk = Storage::disk('public');
    $disk->put($path, 'original photo');
    $job = new CleanUpDeletedAccountProfilePhoto($path, CleanUpDeletedAccountProfilePhoto::fingerprint($path));
    $attempts = 0;
    $retryingDisk = Mockery::mock($disk);
    $retryingDisk->shouldReceive('delete')->twice()->andReturnUsing(static function (string $target) use (&$attempts, $disk): bool {
        if (++$attempts === 1) {
            throw new RuntimeException('Simulated transient storage failure.');
        }

        return $disk->delete($target);
    });
    Storage::set('public', $retryingDisk);
    Queue::connection('database')->push($job, '', 'cleanup-successful-retry-test');

    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'cleanup-successful-retry-test', '--once' => true, '--sleep' => 0]);
    expect(DB::table('jobs')->where('queue', 'cleanup-successful-retry-test')->sole()->attempts)->toBe(1);
    $disk->assertExists($path);
    $this->travel(31)->seconds();
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'cleanup-successful-retry-test', '--once' => true, '--sleep' => 0]);

    $disk->assertMissing($path);
    $this->assertDatabaseMissing('jobs', ['queue' => 'cleanup-successful-retry-test']);
    $this->assertDatabaseMissing('failed_jobs', ['queue' => 'cleanup-successful-retry-test']);
});

test('photo deletion reports pending cleanup on the public login destination only after durable insertion', function () {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);

    $this->actingAs($user)->delete(route('account.permanent-deletion.destroy'), [
        'password' => 'password', 'confirm_permanent_deletion' => true,
    ])->assertRedirect(route('login'))->assertSessionHas('status', "Akun berhasil dihapus\n\nAkun Anda telah berhasil dihapus secara permanen. Penghapusan file foto profil sedang diproses secara otomatis oleh sistem.\n\nJika terjadi kendala, sistem akan mencoba kembali.\n\nJika Anda membutuhkan bantuan lebih lanjut, silakan hubungi tim dukungan melalui email resmi aplikasi.");

    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertDatabaseCount('jobs', 1);
    Storage::disk('public')->assertExists($path);
});
