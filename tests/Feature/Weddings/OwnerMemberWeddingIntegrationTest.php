<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

test('the same owner and member switches authentication entries through logout without changing identity or relationships', function (string $firstEntry, string $secondEntry) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $joined = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $unrelated = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $ownership = WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($joined)->create();
    $userId = $user->id;
    $userCount = User::query()->count();
    $passwordHash = $user->getRawOriginal('password');
    $relationships = $user->weddingMemberships()->orderBy('id')->get()
        ->map(fn (WeddingMember $row): array => $row->getAttributes())->all();

    foreach ([$firstEntry, $secondEntry] as $index => $entry) {
        $this->assertGuest();
        $this->get(route('login.'.$entry))->assertOk()
            ->assertSessionHas('authentication_entry.pending', ['entry' => $entry, 'user_id' => null])
            ->assertSessionMissing('authentication_entry.handoff');
        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'expected_cycle' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('authentication_entry.pending');
        Auth::forgetGuards();
        $this->assertAuthenticatedAs($user);

        if ($entry === 'owner') {
            $response->assertRedirect(route('weddings.show', $owned))
                ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
            $this->get(route('weddings.show', $owned))->assertOk();
        } else {
            $response->assertRedirect(route('dashboard'))
                ->assertSessionHas('authentication_entry.handoff.entry', 'member')
                ->assertSessionHas('authentication_entry.handoff.user_id', $userId);
            $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
                ->assertSessionHas('authentication_entry.handoff.entry', 'member');
        }

        $this->get(route('invited-projects.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('invitedWeddings', 1)
            ->where('invitedWeddings.0.membershipId', $membership->id)
            ->where('invitedWeddings.0.role', 'member')
            ->where('invitedWeddings.0.wedding.id', $joined->id));
        $this->get(route('invited-projects.show', $joined))->assertOk();
        $this->get(route('invited-projects.show', $owned))->assertForbidden();
        $this->get(route('weddings.show', $unrelated))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSessionMissing('authentication_entry.handoff')
            ->assertInertia(fn (Assert $page) => $page
                ->has('accessibleWeddings', 2)
                ->where('accessibleWeddings.0.wedding.id', $owned->id)
                ->where('accessibleWeddings.0.role', 'owner')
                ->where('accessibleWeddings.1.wedding.id', $joined->id)
                ->where('accessibleWeddings.1.role', 'member')
                ->missing('invitedWeddings'));

        if ($index === 0) {
            $this->post(route('logout'))->assertRedirect(route('login.owner'))
                ->assertSessionMissing('authentication_entry.pending')
                ->assertSessionMissing('authentication_entry.handoff');
            Auth::forgetGuards();
            $this->assertGuest();
        }
    }

    $this->assertAuthenticatedAs($user->fresh());
    $this->assertDatabaseCount('users', $userCount);
    $this->assertDatabaseCount('wedding_members', count($relationships));
    expect($user->fresh()->id)->toBe($userId);
    expect($user->fresh()->getRawOriginal('password'))->toBe($passwordHash);
    expect($user->weddingMemberships()->orderBy('id')->get()
        ->map(fn (WeddingMember $row): array => $row->getAttributes())->all())->toBe($relationships);
    $this->assertDatabaseHas('wedding_members', ['id' => $ownership->id, 'user_id' => $userId, 'wedding_id' => $owned->id, 'role' => 'owner']);
    $this->assertDatabaseHas('wedding_members', ['id' => $membership->id, 'user_id' => $userId, 'wedding_id' => $joined->id, 'role' => 'member']);
})->with([
    'owner then member' => ['owner', 'member'],
    'member then owner' => ['member', 'owner'],
]);

test('the same account enters its owned project or its two invited projects according to entry', function (string $entry) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $first = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $second = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $unrelated = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($first)->create();
    WeddingMember::factory()->for($user)->for($second)->create();

    $this->get(route('login.'.$entry))->assertOk();
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'expected_cycle' => '1']);

    if ($entry === 'owner') {
        $response->assertRedirect(route('weddings.show', $owned))->assertSessionHas('authentication_entry.handoff.entry', 'owner');
    } else {
        $response->assertRedirect(route('dashboard'))->assertSessionHas('authentication_entry.handoff.entry', 'member');
        $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
            ->assertSessionHas('authentication_entry.handoff.entry', 'member');
    }
    $this->get(route('invited-projects.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('invitedWeddings', 2)
        ->where('invitedWeddings.0.wedding.id', $first->id)
        ->where('invitedWeddings.1.wedding.id', $second->id));
    $this->get(route('invited-projects.show', $owned))->assertForbidden();
    $this->get(route('invited-projects.show', $first))->assertOk();
    $this->get(route('invited-projects.show', $second))->assertOk();
    $this->get(route('weddings.show', $owned))->assertOk();
    $this->get(route('weddings.show', $unrelated))->assertForbidden();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('wedding_members', 3);
})->with(['owner', 'member']);

test('navigation context preserves independent owner member and unrelated permissions', function (?string $entry) {
    $this->travelTo('2026-09-29');
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $first = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $second = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $unrelated = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($first)->create();
    WeddingMember::factory()->for($user)->for($second)->create();
    $this->actingAs($user);
    if ($entry !== null) {
        $this->withSession(['authentication_entry.handoff' => ['entry' => $entry, 'user_id' => $user->id]]);
    }

    foreach ([$owned, $first, $second, $unrelated] as $wedding) {
        $gate = Gate::forUser($user);
        expect($gate->allows('view', $wedding))->toBe(! $wedding->is($unrelated));
        foreach (['update', 'inviteMember', 'revokeInvitation', 'cancel'] as $ability) {
            expect($gate->allows($ability, $wedding))->toBe($wedding->is($owned));
        }
        expect($gate->allows('leave', $wedding))->toBe($wedding->is($first) || $wedding->is($second));
        expect($gate->allows('restore', $wedding))->toBeFalse();
        expect($gate->allows('delete', $wedding))->toBeFalse();
    }
    $payload = [
        'wedding_name' => 'Updated Owned Wedding',
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-02',
        'venue' => 'Venue',
        'address' => 'Address',
        'city' => 'Bandung',
        'expected_cycle' => '1',
    ];
    $this->put(route('weddings.update', $owned), $payload)->assertSessionHasNoErrors()
        ->assertRedirect(route('weddings.show', $owned));
    $this->assertDatabaseHas('weddings', ['id' => $owned->id, 'wedding_name' => 'Updated Owned Wedding']);
    foreach ([$first, $second, $unrelated] as $wedding) {
        $before = $wedding->fresh()->getAttributes();
        $this->put(route('weddings.update', $wedding), $payload)->assertForbidden();
        $this->post(route('weddings.invitations.store', $wedding), ['email' => 'invitee@example.test', 'expected_cycle' => '1'])->assertForbidden();
        expect($wedding->fresh()->getAttributes())->toBe($before);
    }
    $this->assertDatabaseCount('wedding_invitations', 0);
    $this->assertDatabaseCount('wedding_members', 3);
})->with(['generic' => [null], 'owner' => ['owner'], 'member' => ['member']]);

test('invited selection revalidates a removed or promoted membership for a dual relationship account', function (string $change) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $first = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $second = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'completed']);
    $ownership = WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $membership = WeddingMember::factory()->for($user)->for($first)->create();
    WeddingMember::factory()->for($user)->for($second)->create();
    $this->actingAs($user)->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page
        ->has('invitedWeddings', 2));
    $this->get(route('invited-projects.show', $first))->assertOk();

    if ($change === 'removed') {
        $membership->delete();
        $expectedIds = [$second->id];
    } else {
        $ownership->update(['role' => 'member']);
        $membership->update(['role' => 'owner']);
        $expectedIds = [$owned->id, $second->id];
    }

    $this->get(route('invited-projects.show', $first))->assertForbidden();
    $response = $this->get(route('weddings.show', $first));
    if ($change === 'removed') {
        $response->assertForbidden();
    } else {
        $response->assertOk();
    }
    $this->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page
        ->where('invitedWeddings', fn ($items) => collect($items)->pluck('wedding.id')->all() === $expectedIds));
})->with(['removed', 'owner']);

test('owner readiness depends on the current relationship rather than the navigation entry', function (string $entry) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    $joined = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($joined)->create();

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => ['entry' => $entry, 'user_id' => $user->id]]);

    $this->get(route('weddings.show', $owned))->assertRedirect(route('weddings.onboarding.edit', $owned));
    $this->get(route('weddings.show', $joined))->assertOk();
    $this->get(route('invited-projects.show', $joined))->assertOk();
    $this->get(route('weddings.onboarding.edit', $joined))->assertForbidden();
})->with(['owner', 'member']);
