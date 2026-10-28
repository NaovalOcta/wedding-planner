<?php

use App\Actions\Weddings\ResolveOwnedWedding;
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

function ownerOnboardingPayload(array $overrides = []): array
{
    return array_merge([
        'wedding_name' => 'Fresh Wedding',
        'bride_name' => 'New Bride',
        'groom_name' => 'New Groom',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-02',
        'venue' => 'Fresh Venue',
        'address' => 'Fresh Address',
        'city' => 'Bandung',
    ], $overrides);
}

test('owner handoff with no owned Wedding reaches empty first onboarding without creating a root', function () {
    $owner = User::factory()->create();
    $memberWedding = Wedding::factory()->create();
    WeddingMember::factory()->for($owner)->for($memberWedding)->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
        ->assertRedirect(route('weddings.onboarding.create'))->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(app('request')),
    ])->get(route('weddings.onboarding.create'))
        ->assertOk()
        ->assertJsonPath('component', 'weddings/onboarding')
        ->assertJsonPath('props.weddingId', null)
        ->assertJsonPath('props.onboardingInput', []);

    expect(Wedding::query()->count())->toBe(1);
});

test('owner handoff resolves the actual owned Wedding while preserving member relationships', function () {
    $user = User::factory()->create();
    $memberWedding = Wedding::factory()->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($memberWedding)->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('weddings.show', $owned))->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    $this->get(route('weddings.show', $owned))->assertOk();
    $this->get(route('weddings.show', $memberWedding))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('weddings.show', $owned));
});

test('post wipe owner handoff routes to re-onboarding without exposing stale input', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'onboarding_status' => 'incomplete',
        'wedding_name' => 'Stale Wedding',
        'description' => 'Stale Description',
        'initial_guest_count' => 500,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
        ->assertRedirect(route('weddings.onboarding.edit', $wedding));
    $this->get(route('weddings.show', $wedding))->assertRedirect(route('weddings.onboarding.edit', $wedding));
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(app('request')),
    ])->get(route('weddings.onboarding.edit', $wedding))
        ->assertOk()
        ->assertJsonPath('component', 'weddings/onboarding')
        ->assertJsonPath('props.weddingId', $wedding->id)
        ->assertJsonPath('props.onboardingInput', [])
        ->assertJsonMissingPath('props.wedding');

    expect($wedding->fresh()->description)->toBe('Stale Description');
});

test('empty re-onboarding preserves every persisted attribute and membership during GET', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete', 'description' => 'Protected residue', 'initial_guest_count' => 500]);
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $before = $wedding->fresh()->getRawOriginal();
    $membershipBefore = $membership->fresh()->getRawOriginal();

    $this->actingAs($owner)->get(route('weddings.onboarding.edit', $wedding))
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertInertia(fn (Assert $page) => $page->component('weddings/onboarding', true)
            ->where('weddingId', $wedding->id)->where('onboardingInput', [])->missing('wedding'));

    expect($wedding->fresh()->getRawOriginal())->toBe($before);
    expect($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
    expect(Wedding::query()->count())->toBe(1);
    expect(WeddingMember::query()->count())->toBe(1);
});

test('repeated recovery after handoff consumption does not create a wedding or change member context', function () {
    $user = User::factory()->create();
    $membership = WeddingMember::factory()->for($user)->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->get(route('weddings.onboarding.create'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
    $before = $membership->fresh()->getRawOriginal();

    $this->get(route('dashboard'))->assertRedirect(route('weddings.onboarding.create'));
    $this->get(route('profile.edit'))->assertOk();
    $this->get(route('weddings.onboarding.create'))
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertInertia(fn (Assert $page) => $page->where('weddingId', null)->where('onboardingInput', []));

    expect($membership->fresh()->getRawOriginal())->toBe($before);
    expect(Wedding::query()->count())->toBe(1);
    expect($user->weddingMemberships()->where('role', 'owner')->exists())->toBeFalse();
});

test('recovery without handoff resolves the existing owned root', function (string $readiness, string $destination) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.onboarding.create'))
        ->assertSessionMissing('authentication_entry.handoff')
        ->assertRedirect(route($destination, $wedding));

    expect(Wedding::query()->count())->toBe(1);
})->with([
    'completed' => ['completed', 'weddings.show'],
    'incomplete' => ['incomplete', 'weddings.onboarding.edit'],
]);

test('member and outsider cannot read protected re-onboarding input', function (bool $isMember) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    if ($isMember) {
        WeddingMember::factory()->for($user)->for($wedding)->create();
    }
    $before = $wedding->fresh()->getRawOriginal();

    $this->actingAs($user)->get(route('weddings.onboarding.edit', $wedding))->assertForbidden();

    expect($wedding->fresh()->getRawOriginal())->toBe($before);
})->with(['member' => true, 'outsider' => false]);

test('re-onboarding preserves the same root when optional input is cleared or zero', function (mixed $description, mixed $guestCount, ?int $expectedCount) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete', 'description' => 'Stale', 'initial_guest_count' => 500]);
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload([
        'description' => $description, 'initial_guest_count' => $guestCount,
    ]))->assertSessionHasNoErrors()->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'description' => null, 'initial_guest_count' => $expectedCount, 'onboarding_status' => 'completed']);
    $this->assertDatabaseHas('wedding_members', ['id' => $membership->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    expect(Wedding::query()->count())->toBe(1);
    expect(WeddingMember::query()->count())->toBe(1);
})->with([
    'explicit null' => [null, null, null],
    'blank' => ['', '', null],
    'zero' => ['', '0', 0],
]);

test('re-onboarding overwrites the same root and clears omitted stale optional fields', function () {
    $this->travelTo('2026-10-01');
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'onboarding_status' => 'incomplete',
        'description' => 'Stale Description',
        'initial_guest_count' => 500,
        'wedding_date' => '2025-01-01',
        'wedding_end_date' => '2025-01-02',
    ]);
    $membership = WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $wedding));

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'wedding_name' => 'Fresh Wedding',
        'description' => null,
        'initial_guest_count' => null,
        'status' => 'In Progress',
        'onboarding_status' => 'completed',
    ]);
    $this->assertDatabaseHas('wedding_members', ['id' => $membership->id, 'role' => 'owner']);
    expect(Wedding::query()->count())->toBe(1);
});

test('re-onboarding persists fresh optional input instead of stale values', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'onboarding_status' => 'incomplete',
        'description' => 'Stale Description',
        'initial_guest_count' => 500,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload([
        'description' => 'Fresh Description',
        'initial_guest_count' => 120,
    ]))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'description' => 'Fresh Description',
        'initial_guest_count' => 120,
        'onboarding_status' => 'completed',
    ]);
});

test('invalid re-onboarding leaves technical values and readiness unchanged', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete', 'description' => 'Stale Description']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload(['wedding_name' => '']))
        ->assertSessionHasErrors('wedding_name');

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'description' => 'Stale Description',
        'onboarding_status' => 'incomplete',
    ]);
});

test('member and outsider cannot perform owner re-onboarding', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'incomplete']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($member)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload())->assertForbidden();
    $this->actingAs($outsider)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload())->assertForbidden();

    expect($wedding->fresh()->onboarding_status)->toBe('incomplete');
});

test('completed and unknown readiness cannot enter re-onboarding', function (string $readiness) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.onboarding.edit', $wedding))->assertStatus(409);
    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), ownerOnboardingPayload())
        ->assertSessionHasErrors('wedding');

    expect($wedding->fresh()->onboarding_status)->toBe($readiness);
})->with(['completed', 'not_started']);

test('soft deleted owned root cannot be replaced by first onboarding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $wedding->delete();

    $this->actingAs($owner)->get(route('weddings.onboarding.create'))->assertStatus(409);
    $this->actingAs($owner)->post(route('weddings.store'), ownerOnboardingPayload())->assertSessionHasErrors('wedding');

    expect(Wedding::withTrashed()->count())->toBe(1);
});

test('normal update and lifecycle sync cannot consume incomplete setup', function () {
    $this->travelTo('2026-10-01');
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'onboarding_status' => 'incomplete',
        'status' => 'Planning',
        'wedding_date' => '2025-01-01',
        'wedding_end_date' => '2025-01-02',
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->actingAs($owner)->put(route('weddings.update', $wedding), ownerOnboardingPayload())
        ->assertSessionHasErrors('wedding');
    expect(app(SyncWeddingLifecycle::class)->handle())->toBe(0);
    expect($wedding->fresh()->status)->toBe('Planning');
});

test('resolver classifies two owned relationships as integrity failure without selecting a root', function () {
    $memberships = collect([
        WeddingMember::factory()->owner()->make(),
        WeddingMember::factory()->owner()->make(),
    ]);

    expect(app(ResolveOwnedWedding::class)->classify($memberships))->toBe([
        'state' => 'multiple',
        'wedding' => null,
    ]);
});

test('owner handoff returns integrity response for multiple owned relationships', function () {
    $owner = User::factory()->create();
    $this->get(route('login.owner'));
    $resolver = Mockery::mock(ResolveOwnedWedding::class);
    $resolver->shouldReceive('handle')->once()->andReturn(['state' => 'multiple', 'wedding' => null]);
    app()->instance(ResolveOwnedWedding::class, $resolver);

    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])->assertStatus(409);
});

test('unknown historical readiness returns an explicit integrity result on owner handoff', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'in_progress']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])->assertStatus(409);
    expect($wedding->fresh()->onboarding_status)->toBe('in_progress');
});

test('initial owner authentication creates one root and reaches its project', function () {
    $owner = User::factory()->create();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
        ->assertRedirect(route('weddings.onboarding.create'));
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(app('request')),
    ])->get(route('weddings.onboarding.create'))->assertOk()->assertJsonPath('props.weddingId', null);
    $response = $this->post(route('weddings.store'), ownerOnboardingPayload())->assertSessionHasNoErrors();
    $wedding = Wedding::query()->sole();
    $response->assertRedirect(route('weddings.show', $wedding));
    $this->get(route('weddings.show', $wedding))->assertOk();
    expect($owner->weddingMemberships()->sole()->role)->toBe('owner');
    expect($owner->weddingMemberships()->sole()->wedding_id)->toBe($wedding->id);
});

test('owner authentication preserves the trashed root integrity failure', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $wedding->delete();
    $this->get(route('login.owner'));
    $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])->assertStatus(409);
    expect(Wedding::withTrashed()->count())->toBe(1);
});
