<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Jobs\CleanUpDeletedAccountProfilePhoto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['filesystems.disks.public.driver' => 's3']);
});

test('permanent deletion records the stored object and the job removes it', function () {
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'original photo');
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create(['profile_photo' => $path]);

    app(PermanentlyDeleteAccount::class)->handle($user);

    $this->assertModelMissing($user);
    $this->assertDatabaseCount('jobs', 1);
    expect(DB::table('jobs')->value('payload'))->toContain(hash('sha256', 'original photo'));

    (new CleanUpDeletedAccountProfilePhoto($path, hash('sha256', 'original photo')))->handle();

    Storage::disk('public')->assertMissing($path);
});

test('a replaced object is never removed', function () {
    $path = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($path, 'replacement photo');

    expect(fn () => (new CleanUpDeletedAccountProfilePhoto($path, hash('sha256', 'original photo')))->handle())
        ->toThrow(RuntimeException::class, '[unsafe_target]');

    Storage::disk('public')->assertExists($path);
});
