<?php

use App\Actions\Weddings\CreateWedding;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Inertia\Testing\AssertableInertia as Assert;

function weddingCreationPayload(array $overrides = []): array
{
    return array_merge([
        'wedding_name' => 'Rani and Dimas Wedding',
        'bride_name' => 'Rani',
        'groom_name' => 'Dimas',
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
        'description' => 'Perayaan pernikahan Rani dan Dimas.',
        'initial_guest_count' => 250,
        'venue' => 'Gedung Serbaguna',
        'address' => 'Jl. Mawar No. 1',
        'city' => 'Jakarta',
    ], $overrides);
}

test('creates a Wedding with server-owned values and creator ownership', function () {
    $user = User::factory()->create();
    $payload = weddingCreationPayload();

    $response = $this->actingAs($user)->post(route('weddings.store'), $payload);

    $wedding = Wedding::query()->where('wedding_name', $payload['wedding_name'])->firstOrFail();

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));
    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_name' => $payload['wedding_name'],
        'bride_name' => $payload['bride_name'],
        'groom_name' => $payload['groom_name'],
        'wedding_date' => $payload['wedding_date'],
        'wedding_end_date' => $payload['wedding_end_date'],
        'description' => $payload['description'],
        'initial_guest_count' => $payload['initial_guest_count'],
        'venue' => $payload['venue'],
        'address' => $payload['address'],
        'city' => $payload['city'],
        'status' => 'Planning',
        'rsvp_deadline_days_before' => 15,
        'onboarding_status' => 'completed',
    ]);
    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $user->id,
        'wedding_id' => $wedding->id,
        'role' => 'owner',
    ]);
    expect(WeddingMember::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
});

test('persists nullable approved client input', function () {
    $user = User::factory()->create();
    $payload = weddingCreationPayload([
        'description' => null,
        'initial_guest_count' => null,
    ]);

    $this->actingAs($user)->post(route('weddings.store'), $payload);

    $this->assertDatabaseHas('weddings', [
        'wedding_name' => $payload['wedding_name'],
        'description' => null,
        'initial_guest_count' => null,
    ]);
});

test('direct creation without owner handoff preserves existing member relationships', function (bool $memberEntry) {
    $user = User::factory()->create();
    $membership = WeddingMember::factory()->for($user)->create();
    $before = $membership->fresh()->getRawOriginal();

    if ($memberEntry) {
        $this->get(route('login.member'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('invited-projects.index'))->assertSessionMissing('authentication_entry.handoff');
    }

    $response = $this->actingAs($user)->post(route('weddings.store'), weddingCreationPayload(['initial_guest_count' => '0']))
        ->assertSessionMissing('authentication_entry.handoff')->assertSessionHasNoErrors();

    $owned = $user->weddingMemberships()->where('role', 'owner')->sole();
    $response->assertRedirect(route('weddings.show', $owned->wedding_id));
    $this->assertDatabaseHas('weddings', ['id' => $owned->wedding_id, 'initial_guest_count' => 0, 'status' => 'Planning']);
    expect($membership->fresh()->getRawOriginal())->toBe($before);
    expect(Wedding::query()->count())->toBe(2);
    expect(WeddingMember::query()->count())->toBe(2);
})->with(['no entry' => false, 'consumed member entry' => true]);

test('rejects invalid wedding form values without partially persisting a root', function (array $overrides, array $errors) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('weddings.store'), weddingCreationPayload($overrides))
        ->assertSessionHasErrors($errors);

    expect(Wedding::query()->count())->toBe(0);
    expect(WeddingMember::query()->count())->toBe(0);
})->with([
    'required location' => [['venue' => '', 'city' => '', 'address' => ''], ['venue', 'city', 'address']],
    'required couple' => [['bride_name' => '', 'groom_name' => ''], ['bride_name', 'groom_name']],
    'name too long' => [['wedding_name' => str_repeat('W', 256)], ['wedding_name']],
    'location too long' => [['venue' => str_repeat('V', 256), 'city' => str_repeat('C', 256), 'address' => str_repeat('A', 256)], ['venue', 'city', 'address']],
    'invalid date format' => [['wedding_date' => '12/06/2027'], ['wedding_date']],
    'negative guest count' => [['initial_guest_count' => -1], ['initial_guest_count']],
    'fractional guest count' => [['initial_guest_count' => '2.5'], ['initial_guest_count']],
]);

test('creates a single-day wedding when wedding_end_date equals wedding_date', function () {
    $user = User::factory()->create();
    $payload = weddingCreationPayload([
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
    ]);

    $this->actingAs($user)->post(route('weddings.store'), $payload)->assertSessionHasNoErrors();

    $this->assertDatabaseHas('weddings', [
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
    ]);
});

test('creates a multi-day wedding when wedding_end_date is after wedding_date', function () {
    $user = User::factory()->create();
    $payload = weddingCreationPayload([
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-14',
    ]);

    $this->actingAs($user)->post(route('weddings.store'), $payload)->assertSessionHasNoErrors();

    $this->assertDatabaseHas('weddings', [
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-14',
    ]);
});

test('redirects guests to login without creating a Wedding', function () {
    $payload = weddingCreationPayload();

    $this->post(route('weddings.store'), $payload)->assertRedirect(route('login'));

    $this->assertDatabaseMissing('weddings', ['wedding_name' => $payload['wedding_name']]);
});

test('redirects unverified users without creating a Wedding', function () {
    $user = User::factory()->unverified()->create();
    $payload = weddingCreationPayload();

    $this->actingAs($user)
        ->post(route('weddings.store'), $payload)
        ->assertRedirect(route('verification.notice'));

    $this->assertDatabaseMissing('weddings', ['wedding_name' => $payload['wedding_name']]);
});

test('rejects invalid Wedding input without partial persistence', function () {
    $user = User::factory()->create();
    $payload = weddingCreationPayload([
        'wedding_name' => '',
        'wedding_end_date' => '2027-06-11',
    ]);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('weddings.store'), $payload)
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors(['wedding_name', 'wedding_end_date']);

    expect(Wedding::query()->count())->toBe(0);
    expect(WeddingMember::query()->count())->toBe(0);
});

test('ignores client attempts to override system and ownership values', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $payload = weddingCreationPayload([
        'status' => 'Cancelled',
        'rsvp_deadline_days_before' => 0,
        'onboarding_status' => 'in_progress',
        'user_id' => $otherUser->id,
        'owner_id' => $otherUser->id,
        'role' => 'member',
    ]);

    $this->actingAs($user)->post(route('weddings.store'), $payload);

    $wedding = Wedding::query()->where('wedding_name', $payload['wedding_name'])->firstOrFail();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
        'rsvp_deadline_days_before' => 15,
        'onboarding_status' => 'completed',
    ]);
    $this->assertDatabaseHas('wedding_members', [
        'user_id' => $user->id,
        'wedding_id' => $wedding->id,
        'role' => 'owner',
    ]);
    $this->assertDatabaseMissing('wedding_members', [
        'user_id' => $otherUser->id,
        'wedding_id' => $wedding->id,
    ]);
});

test('rolls back Wedding creation when creator membership cannot be persisted', function () {
    $user = User::factory()->make(['id' => 999_999]);
    $payload = weddingCreationPayload(['wedding_name' => 'Atomic Wedding']);

    expect(fn () => app(CreateWedding::class)->handle($user, $payload))->toThrow(ModelNotFoundException::class);

    $this->assertDatabaseMissing('weddings', ['wedding_name' => $payload['wedding_name']]);
});

test('renders the Wedding Project route for an authorized owner', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->actingAs($user)
        ->get(route('weddings.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
});

test('returns 403 for a non-member visiting a Wedding Project route', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($user)
        ->get(route('weddings.show', $wedding))
        ->assertForbidden();
});

test('rejects a second Wedding even when the existing root needs re-onboarding', function (string $readiness) {
    $owner = User::factory()->create();
    $existingWedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
    WeddingMember::factory()->owner()->for($owner)->for($existingWedding)->create();

    $this->actingAs($owner)->post(route('weddings.store'), weddingCreationPayload())
        ->assertSessionHasErrors('wedding');

    expect(Wedding::query()->count())->toBe(1);
    expect(WeddingMember::query()->where('user_id', $owner->id)->where('role', 'owner')->count())->toBe(1);
})->with(['completed', 'incomplete']);
