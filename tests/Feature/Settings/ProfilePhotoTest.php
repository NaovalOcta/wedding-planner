<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('shared avatar belongs to the authenticated account and hides private storage and auth fields', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $other = User::factory()->create();
    $userPath = 'profile-photos/'.str_repeat('a', 40).'.jpg';
    Storage::disk('public')->put($userPath, 'current photo');
    $user->forceFill(['profile_photo' => $userPath])->save();
    $otherPath = 'profile-photos/'.str_repeat('b', 40).'.jpg';
    Storage::disk('public')->put($otherPath, 'other photo');
    $other->forceFill(['profile_photo' => $otherPath])->save();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.id', $user->id)->where('auth.user.avatar', Storage::disk('public')->url($userPath))
        ->where('profile.can_remove_profile_photo', true)
        ->missing('auth.user.profile_photo')->missing('auth.user.password')->missing('auth.user.remember_token')
        ->missing('auth.user.two_factor_secret')->missing('auth.user.two_factor_recovery_codes')
        ->missing('auth.user.authentication_identities'));
});

test('profile mutations preserve an authorized wedding context', function (string $mutation): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();
    $query = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->getKey()];
    $profileUrl = route('profile.edit', $query);

    if ($mutation === 'remove') {
        $path = 'profile-photos/'.str_repeat('c', 40).'.jpg';
        Storage::disk('public')->put($path, 'synthetic photo fixture');
        $user->forceFill(['profile_photo' => $path])->save();
    }

    $response = match ($mutation) {
        'profile' => $this->actingAs($user)->patch(route('profile.update', $query), [
            'name' => 'Updated Profile Name',
            'email' => $user->email,
        ]),
        'upload' => $this->actingAs($user)->put(route('profile-photo.update', $query), [
            'photo' => UploadedFile::fake()->image('context-photo.png', 2, 3),
        ]),
        'remove' => $this->actingAs($user)->delete(route('profile-photo.destroy', $query)),
    };

    $response->assertSessionHasNoErrors()->assertRedirect($profileUrl);

    $this->get($profileUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.weddingId', (string) $wedding->getKey())
        ->where('navigationContext.returnTarget', route('weddings.show', (string) $wedding->getKey(), false)));
})->with([
    'profile information save' => ['profile'],
    'photo upload' => ['upload'],
    'photo removal' => ['remove'],
]);

test('profile mutation preserves an authorized wedding identifier beyond the JavaScript safe integer boundary', function (): void {
    $user = User::factory()->create();
    $weddingId = '9007199254740993';
    $wedding = Wedding::factory()->create(['id' => $weddingId]);
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $query = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => $weddingId];

    $this->actingAs($user)->patch(route('profile.update', $query), [
        'name' => 'Updated Profile Name',
        'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit', $query));

    $this->get(route('profile.edit', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.state', 'ready')
        ->where('navigationContext.weddingId', $weddingId));
});

test('profile mutation falls back to account when a wedding hint is foreign or revoked', function (string $state): void {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $query = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->getKey()];
    $profileUrl = route('profile.edit', $query);

    if ($state === 'foreign') {
        $owner = User::factory()->create();
        WeddingMember::factory()->for($owner)->for($wedding)->owner()->create();
    } else {
        $membership = WeddingMember::factory()->for($user)->for($wedding)->owner()->create();
        $this->actingAs($user)->get($profileUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->getKey()));
        $membership->delete();
    }

    $this->actingAs($user)->patch(route('profile.update', $query), [
        'name' => 'Updated Account Name',
        'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigationContext.origin', 'account')
        ->where('navigationContext.weddingId', null));
})->with([
    'foreign' => ['foreign'],
    'revoked' => ['revoked'],
]);

test('profile mutations keep independent wedding contexts across tabs', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $firstWedding = Wedding::factory()->create();
    $secondWedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($firstWedding)->owner()->create();
    WeddingMember::factory()->for($user)->for($secondWedding)->create();
    $firstQuery = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $firstWedding->getKey()];
    $secondQuery = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $secondWedding->getKey()];

    $this->actingAs($user)->patch(route('profile.update', $firstQuery), [
        'name' => 'First tab profile',
        'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit', $firstQuery));

    $this->actingAs($user)->put(route('profile-photo.update', $secondQuery), [
        'photo' => UploadedFile::fake()->image('second-tab.png', 2, 3),
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit', $secondQuery));

    foreach ([[$firstWedding, $firstQuery], [$secondWedding, $secondQuery]] as [$wedding, $query]) {
        $this->get(route('profile.edit', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('navigationContext.state', 'ready')
            ->where('navigationContext.weddingId', (string) $wedding->getKey()));
    }
});

test('invalid photo upload preserves the prior photo and caller context', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();
    $path = 'profile-photos/'.str_repeat('d', 40).'.jpg';
    Storage::disk('public')->put($path, 'synthetic current photo');
    $user->forceFill(['profile_photo' => $path])->save();
    $query = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->getKey()];
    $profileUrl = route('profile.edit', $query);

    $this->from($profileUrl)->actingAs($user)
        ->put(route('profile-photo.update', $query), ['photo' => UploadedFile::fake()->image('invalid.gif')])
        ->assertSessionHasErrors('photo')
        ->assertRedirect($profileUrl);

    expect($user->fresh()->profile_photo)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

test('profile validation errors preserve the caller context', function (): void {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $query = ['nav_origin' => 'wedding-dashboard', 'nav_wedding' => (string) $wedding->getKey()];
    $profileUrl = route('profile.edit', $query);

    $this->from($profileUrl)->actingAs($user)
        ->patch(route('profile.update', $query), ['name' => '', 'email' => $user->email])
        ->assertSessionHasErrors('name')
        ->assertRedirect($profileUrl);
});

test('ambiguous profile navigation hints fall back to the named Account Profile route', function (): void {
    $user = User::factory()->create();
    $mutationUrl = route('profile.update').'?nav_origin=wedding-dashboard&nav_origin=account&nav_wedding=1';

    $this->actingAs($user)->patch($mutationUrl, [
        'name' => 'Updated Account Name',
        'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
});

test('invalid or missing stored photos use the shared avatar fallback', function (string $path): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $user->forceFill(['profile_photo' => $path])->save();

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.avatar', null)->where('profile.profile_photo_url', null)
        ->where('profile.can_remove_profile_photo', true)->missing('auth.user.profile_photo'));
})->with(['missing generated file' => ['profile-photos/'.str_repeat('a', 40).'.jpg'], 'traversal' => ['../private.txt'], 'external URL' => ['https://example.com/private'], 'malformed path' => ['private/account-photo.jpg']]);

test('an account without a persisted photo has no removal capability', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('profile.profile_photo_url', null)
        ->where('profile.can_remove_profile_photo', false)
        ->missing('auth.user.profile_photo'));
});

test('unavailable photo storage preserves the Profile page with avatar fallback', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['profile_photo' => 'profile-photos/'.str_repeat('a', 40).'.jpg'])->save();
    Storage::shouldReceive('disk')->with('public')->andThrow(new RuntimeException('Photo storage unavailable.'));

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.avatar', null)->where('profile.profile_photo_url', null)
        ->where('profile.can_remove_profile_photo', true)->missing('auth.user.profile_photo'));
});

test('account menu receives the current uploaded photo and clears it after removal', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('profile-photo.update'), [
        '_method' => 'put',
        'photo' => UploadedFile::fake()->image('photo.jpg'),
    ])->assertRedirect(route('profile.edit'));

    $photoUrl = $user->fresh()->profilePhotoUrl();
    $this->actingAs($user->fresh())->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.avatar', $photoUrl)
        ->where('profile.profile_photo_url', $photoUrl)
        ->where('profile.can_remove_profile_photo', true));

    $this->delete(route('profile-photo.destroy'))->assertRedirect(route('profile.edit'));
    $this->actingAs($user->fresh())->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.avatar', null)
        ->where('profile.profile_photo_url', null)
        ->where('profile.can_remove_profile_photo', false));
});

test('a synthetic uploaded PNG persists with the same bytes and current Profile URL', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $photo = UploadedFile::fake()->image('known-profile.png', 2, 3);
    $uploadedBytes = file_get_contents($photo->getRealPath());
    expect($uploadedBytes)->toBeString();
    $uploadedImage = getimagesizefromstring($uploadedBytes);
    expect($uploadedImage)->toBeArray();
    expect($uploadedImage[0])->toBe(2);
    expect($uploadedImage[1])->toBe(3);
    expect($uploadedImage['mime'])->toBe('image/png');

    $this->actingAs($user)->put(route('profile-photo.update'), ['photo' => $photo])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    $disk = Storage::disk('public');
    $path = $user->fresh()->profile_photo;
    $disk->assertExists($path);
    $storedBytes = $disk->get($path);
    expect(hash('sha256', $storedBytes))->toBe(hash('sha256', $uploadedBytes));
    $storedImage = getimagesizefromstring($storedBytes);
    expect($storedImage)->toBeArray();
    expect($storedImage[0])->toBe(2);
    expect($storedImage[1])->toBe(3);
    expect($storedImage['mime'])->toBe('image/png');
    $photoUrl = $user->fresh()->profilePhotoUrl();
    expect($photoUrl)->toBe($disk->url($path));

    $this->actingAs($user->fresh())->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('profile.profile_photo_url', $photoUrl)
        ->where('profile.can_remove_profile_photo', true)
        ->where('auth.user.avatar', $photoUrl));
});

test('a failed local photo URL read leaves its persisted reference intact', function (): void {
    Storage::fake('public');
    $path = 'profile-photos/'.str_repeat('e', 40).'.jpg';
    Storage::disk('public')->put($path, 'synthetic photo fixture');
    $user = User::factory()->create(['profile_photo' => $path]);
    $photoUrl = $user->profilePhotoUrl();

    expect($photoUrl)->toBe(Storage::disk('public')->url($path));
    $localPhotoResponse = $this->actingAs($user)->get($photoUrl);
    $this->assertContains($localPhotoResponse->status(), [403, 404]);
    expect($user->fresh()->profile_photo)->toBe($path);
    Storage::disk('public')->assertExists($path);

    $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('profile.profile_photo_url', $photoUrl)
        ->where('profile.can_remove_profile_photo', true)
        ->where('auth.user.avatar', $photoUrl));
});

test('guests cannot manage profile photos', function () {
    $photo = UploadedFile::fake()->image('photo.jpg');

    $this->put(route('profile-photo.update'), ['photo' => $photo])
        ->assertRedirect(route('login.owner'));
    $this->delete(route('profile-photo.destroy'))
        ->assertRedirect(route('login.owner'));
});

test('multipart photo upload uses the canonical put route and leaves profile information unchanged', function (): void {
    Storage::fake('public');
    $user = User::factory()->create(['phone_number' => null]);
    $name = $user->name;
    $email = $user->email;

    $this->actingAs($user)->post(route('profile-photo.update'), [
        '_method' => 'put',
        'photo' => UploadedFile::fake()->image('photo.jpg'),
        'name' => 'not part of the photo mutation',
        'email' => 'ignored@example.com',
        'phone_number' => '1234567890',
    ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $name, 'email' => $email, 'phone_number' => null]);
    Storage::disk('public')->assertExists($user->fresh()->profile_photo);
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
