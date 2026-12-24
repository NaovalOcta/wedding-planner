<?php

use App\Actions\Weddings\ResolveOwnedWedding;
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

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
        'expected_cycle' => '1',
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
    $this->get(route('dashboard'))->assertOk();
});

test('post wipe owner handoff routes to re-onboarding with same-root prefill and the current epoch', function () {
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
        ->assertJsonPath('props.weddingId', (string) $wedding->id)
        ->assertJsonPath('props.expectedCycle', '1')
        ->assertJsonPath('props.onboardingInput.wedding_name', 'Stale Wedding')
        ->assertJsonPath('props.onboardingInput.description', 'Stale Description')
        ->assertJsonPath('props.onboardingInput.initial_guest_count', 500)
        ->assertJsonMissingPath('props.wedding');

    expect($wedding->fresh()->description)->toBe('Stale Description');
});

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
