<?php

use App\Enums\AuthenticationEntry;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

test('member login handoff navigates to invited weddings while selection authorizes the current relationship', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();

    $this->get(route('login.member'))->assertOk()
        ->assertSessionHas('authentication_entry.pending.entry', AuthenticationEntry::Member->value);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('authentication_entry.handoff.entry', AuthenticationEntry::Member->value)
        ->assertSessionHas('authentication_entry.handoff.user_id', $user->id);
    $this->assertAuthenticatedAs($user);

    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $listing = $this->get(route('invited-projects.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->has('invitedWeddings', 1)
            ->where('invitedWeddings.0.membershipId', $membership->id)
            ->where('invitedWeddings.0.wedding.id', $wedding->id));
    $selectedId = $listing->inertiaProps('invitedWeddings.0.wedding.id');

    $this->get(route('invited-projects.show', $selectedId))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project/dashboard')->missing('invitedWeddings'));
    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id, 'user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'member',
    ]);
    $this->assertDatabaseCount('wedding_members', 1);

    $membership->delete();

    $this->get(route('invited-projects.show', $selectedId))->assertForbidden();
    $this->get(route('weddings.show', $selectedId))->assertForbidden();
});

test('direct invited index returns zero to many member summaries without automatic selection', function (int $count) {
    $user = User::factory()->create();
    $weddings = Wedding::factory()->count($count)->create(['status' => 'Planning']);
    $expected = [];
    foreach ($weddings->reverse() as $wedding) {
        $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
        $expected[$wedding->id] = [
            'membershipId' => $membership->id,
            'role' => 'member',
            'wedding' => [
                'id' => $wedding->id,
                'weddingName' => $wedding->wedding_name,
                'wedding_name' => $wedding->wedding_name,
                'status' => 'Planning',
            ],
        ];
    }
    ksort($expected);

    $this->actingAs($user)->get(route('invited-projects.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('invitedWeddings', array_values($expected)));
    expect(Wedding::query()->count())->toBe($count);
})->with([0, 1, 3]);

test('invited listing excludes owner only and unrelated weddings despite client input', function (int $memberCount) {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($owned)->owner()->create();
    $members = Wedding::factory()->count($memberCount)->create(['status' => 'Planning']);
    foreach ($members as $wedding) {
        WeddingMember::factory()->for($user)->for($wedding)->create();
    }
    $outsiderMembership = WeddingMember::factory()->create();

    $this->actingAs($user)->get(route('invited-projects.index', [
        'user_id' => $outsiderMembership->user_id,
        'role' => 'owner',
        'wedding_id' => $owned->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('invitedWeddings', $memberCount)
        ->where('invitedWeddings', fn ($items) => collect($items)->pluck('wedding.id')->all() === $members->modelKeys()));
})->with([0, 2]);

test('direct member selection renders the shared resource without a handoff', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning', 'onboarding_status' => 'incomplete']);
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $authorizationCount = 0;
    Gate::after(function (User $authorizedUser, string $ability, ?bool $result, array $arguments) use (&$authorizationCount, $wedding): void {
        if ($ability === 'view' && $arguments[0] instanceof Wedding && $arguments[0]->is($wedding)) {
            $authorizationCount++;
        }
    });

    $this->actingAs($user)->get(route('invited-projects.show', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('project/dashboard')->missing('invitedWeddings'));
    expect($authorizationCount)->toBe(1);
});

test('filtered invited summaries remain an array in deterministic order', function () {
    $user = User::factory()->create();
    $cancelled = Wedding::factory()->create(['status' => 'Cancelled']);
    $visible = Wedding::factory()->create(['status' => 'Planning']);
    $deleted = Wedding::factory()->create(['status' => 'Planning']);
    foreach ([$cancelled, $visible, $deleted] as $wedding) {
        WeddingMember::factory()->for($user)->for($wedding)->create();
    }
    $deleted->delete();

    $this->actingAs($user)->get(route('invited-projects.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('invitedWeddings', 1)->where('invitedWeddings.0.wedding.id', $visible->id));
});

test('selection rejects manipulated identifiers and owner only relationships', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($owned)->owner()->create();
    $memberWedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($memberWedding)->create();
    $unrelated = WeddingMember::factory()->create();

    $this->actingAs($user)->get(route('invited-projects.show', $owned))->assertForbidden();
    $this->get(route('invited-projects.show', [
        'wedding' => $unrelated->wedding_id, 'role' => 'member', 'user_id' => $unrelated->user_id,
    ]))->assertForbidden();
    $this->get(route('invited-projects.show', $memberWedding))->assertOk();
});

test('membership removal or role change is enforced on the next request', function (string $change) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->actingAs($user)->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->has('invitedWeddings', 1));
    $this->get(route('invited-projects.show', $wedding))->assertOk();

    if ($change === 'removed') {
        $membership->delete();
    } else {
        $membership->update(['role' => 'owner']);
    }

    $this->get(route('invited-projects.show', $wedding))->assertForbidden();
    $this->get(route('weddings.show', $wedding))->assertStatus($change === 'removed' ? 403 : 200);
    $this->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->where('invitedWeddings', []));
})->with(['removed', 'owner']);

test('cancelled weddings are excluded and denied after an earlier valid list', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $this->actingAs($user)->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->has('invitedWeddings', 1));
    $this->get(route('invited-projects.show', $wedding))->assertOk();
    $this->get(route('weddings.show', $wedding))->assertOk();
    $wedding->update(['status' => 'Cancelled']);

    $this->get(route('invited-projects.show', $wedding))->assertForbidden();
    $this->get(route('weddings.show', $wedding))->assertForbidden();
    $this->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->where('invitedWeddings', []));
});

test('soft deleted weddings are excluded and unavailable through member binding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $wedding->delete();

    $this->actingAs($user)->get(route('invited-projects.index'))->assertInertia(fn (Assert $page) => $page->where('invitedWeddings', []));
    $this->get(route('invited-projects.show', $wedding))->assertNotFound();
    $this->get(route('invited-projects.show', $wedding->id + 1))->assertNotFound();
});

test('wedding endpoints preserve authentication verification and account active gates', function (string $account, string $destination) {
    $wedding = Wedding::factory()->create(['status' => 'Planning']);
    if ($account !== 'guest') {
        $factory = User::factory();
        $user = match ($account) {
            'unverified' => $factory->unverified()->create(),
            'deactivated' => $factory->deactivatedAt()->create(),
        };
        WeddingMember::factory()->for($user)->for($wedding)->create();
        $this->actingAs($user);
    }

    $this->get(route('invited-projects.index'))->assertRedirect(route($destination));
    $this->get(route('invited-projects.show', $wedding))->assertRedirect(route($destination));
    $this->get(route('weddings.show', $wedding))->assertRedirect(route($destination));
})->with([
    'guest' => ['guest', 'login.owner'],
    'unverified' => ['unverified', 'verification.notice'],
    'deactivated' => ['deactivated', 'account.reactivate.show'],
]);
