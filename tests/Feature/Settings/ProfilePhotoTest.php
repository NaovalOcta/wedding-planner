<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('guests cannot manage profile photos', function () {
    $photo = UploadedFile::fake()->image('photo.jpg');

    $this->put(route('profile-photo.update'), ['photo' => $photo])
        ->assertRedirect(route('login'));
    $this->delete(route('profile-photo.destroy'))
        ->assertRedirect(route('login'));
});

test('accepts each supported profile photo format', function (string $extension): void {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image("photo.{$extension}", 100, 200),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $path = $user->fresh()->profile_photo;

    expect($path)->toStartWith('profile-photos/');
    expect($path)->not->toContain('://');
    Storage::disk('public')->assertExists($path);
})->with(['jpg', 'jpeg', 'png', 'webp']);

test('accepts a non-square profile photo', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image('wide-photo.jpg', 320, 100),
        ])
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertExists($user->fresh()->profile_photo);
});

test('profile photo mutations ignore a client supplied user and path', function () {
    Storage::fake('public');
    $otherPath = 'profile-photos/other-user.jpg';
    Storage::disk('public')->put($otherPath, 'other photo');
    $user = User::factory()->create();
    $otherUser = User::factory()->create(['profile_photo' => $otherPath]);

    $this->actingAs($user)->put(route('profile-photo.update'), [
        'photo' => UploadedFile::fake()->image('photo.jpg'),
        'user_id' => $otherUser->id,
        'profile_photo' => $otherPath,
    ])->assertRedirect(route('profile.edit'));

    expect($otherUser->fresh()->profile_photo)->toBe($otherPath);
    expect($user->fresh()->profile_photo)->not->toBe($otherPath);
    Storage::disk('public')->assertExists($otherPath);

    $this->delete(route('profile-photo.destroy'), ['user_id' => $otherUser->id])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->profile_photo)->toBeNull();
    expect($otherUser->fresh()->profile_photo)->toBe($otherPath);
    Storage::disk('public')->assertExists($otherPath);
});

test('rejects unsupported, non-image, and oversized profile photos', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image('photo.gif'),
        ])
        ->assertSessionHasErrors('photo');

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->create('photo.jpg', 100, 'text/plain'),
        ])
        ->assertSessionHasErrors('photo');

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image('large-photo.jpg')->size(2049),
        ])
        ->assertSessionHasErrors('photo');

    expect($user->fresh()->profile_photo)->toBeNull();
    Storage::disk('public')->assertDirectoryEmpty('profile-photos');
});

test('replaces a profile photo only after the new path is saved', function () {
    Storage::fake('public');

    $oldPath = 'profile-photos/old-photo.jpg';
    Storage::disk('public')->put($oldPath, 'old photo');
    $user = User::factory()->create(['profile_photo' => $oldPath]);

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image('new-photo.jpg'),
        ])
        ->assertSessionHasNoErrors();

    $newPath = $user->fresh()->profile_photo;

    expect($newPath)->not->toBe($oldPath);
    Storage::disk('public')->assertExists($newPath);
    Storage::disk('public')->assertMissing($oldPath);
});

test('a storage failure leaves the existing profile photo unchanged', function () {
    Storage::fake('public');

    $oldPath = 'profile-photos/old-photo.jpg';
    $fakeDisk = Storage::disk('public');
    $fakeDisk->put($oldPath, 'old photo');
    $user = User::factory()->create(['profile_photo' => $oldPath]);
    $disk = Mockery::mock();
    $disk->shouldReceive('putFile')->once()->andReturnFalse();
    Storage::shouldReceive('disk')->once()->with('public')->andReturn($disk);

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)->put(route('profile-photo.update'), [
        'photo' => UploadedFile::fake()->image('new-photo.jpg'),
    ]))->toThrow(RuntimeException::class);

    expect($user->fresh()->profile_photo)->toBe($oldPath);
    $fakeDisk->assertExists($oldPath);
});

test('a database failure cleans the new file and retains the previous profile photo', function () {
    Storage::fake('public');

    $oldPath = 'profile-photos/old-photo.jpg';
    $disk = Storage::disk('public');
    $disk->put($oldPath, 'old photo');
    $user = User::factory()->create(['profile_photo' => $oldPath]);

    User::saving(static fn (): false => false);

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)->put(route('profile-photo.update'), [
        'photo' => UploadedFile::fake()->image('new-photo.jpg'),
    ]))->toThrow(RuntimeException::class);

    expect($user->fresh()->profile_photo)->toBe($oldPath);
    $disk->assertExists($oldPath);
    $disk->assertCount('profile-photos', 1);
});

test('removes a profile photo and treats an absent photo as idempotent', function () {
    Storage::fake('public');

    $path = 'profile-photos/current-photo.jpg';
    $disk = Storage::disk('public');
    $disk->put($path, 'current photo');
    $user = User::factory()->create(['profile_photo' => $path]);

    $this->actingAs($user)
        ->delete(route('profile-photo.destroy'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->profile_photo)->toBeNull();
    $disk->assertMissing($path);

    $this->actingAs($user)
        ->delete(route('profile-photo.destroy'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));
});

test('a failed remove save retains the previous profile photo and file', function () {
    Storage::fake('public');

    $path = 'profile-photos/current-photo.jpg';
    $disk = Storage::disk('public');
    $disk->put($path, 'current photo');
    $user = User::factory()->create(['profile_photo' => $path]);

    User::saving(static fn (): false => false);

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)->delete(route('profile-photo.destroy')))
        ->toThrow(RuntimeException::class);

    expect($user->fresh()->profile_photo)->toBe($path);
    $disk->assertExists($path);
});

test('a cleanup failure leaves the committed profile photo state authoritative', function () {
    Storage::fake('public');

    $oldPath = 'profile-photos/old-photo.jpg';
    $user = User::factory()->create(['profile_photo' => $oldPath]);
    $disk = Mockery::mock();
    $disk->shouldReceive('putFile')->once()->andReturn('profile-photos/new-photo.jpg');
    $disk->shouldReceive('delete')->once()->with($oldPath)->andReturnFalse();
    Storage::shouldReceive('disk')->twice()->with('public')->andReturn($disk);

    $this->actingAs($user)
        ->put(route('profile-photo.update'), [
            'photo' => UploadedFile::fake()->image('new-photo.jpg'),
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->profile_photo)->toBe('profile-photos/new-photo.jpg');
});

test('a stale photo replacement uses the locked latest photo instead of deleting a stale path', function () {
    Storage::fake('public');
    $stalePath = 'profile-photos/stale-photo.jpg';
    $latestPath = 'profile-photos/latest-photo.jpg';
    Storage::disk('public')->put($stalePath, 'unrelated retained photo');
    Storage::disk('public')->put($latestPath, 'latest photo');
    $user = User::factory()->create(['profile_photo' => $stalePath]);
    User::query()->whereKey($user->id)->update(['profile_photo' => $latestPath]);

    $this->actingAs($user)->put(route('profile-photo.update'), ['photo' => UploadedFile::fake()->image('new.jpg')])
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertExists($stalePath);
    Storage::disk('public')->assertMissing($latestPath);
    Storage::disk('public')->assertExists($user->fresh()->profile_photo);
});

test('removing a shared persisted photo preserves the other account file', function () {
    Storage::fake('public');
    $path = 'profile-photos/shared-photo.jpg';
    Storage::disk('public')->put($path, 'shared photo');
    $user = User::factory()->create(['profile_photo' => $path]);
    $other = User::factory()->create(['profile_photo' => $path]);

    $this->actingAs($user)->delete(route('profile-photo.destroy'))->assertSessionHasNoErrors();

    expect($user->fresh()->profile_photo)->toBeNull();
    expect($other->fresh()->profile_photo)->toBe($path);
    Storage::disk('public')->assertExists($path);
});
