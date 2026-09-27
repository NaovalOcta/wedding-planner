<?php

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Enums\AuthenticationEntry;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Policies\WeddingPolicy;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

test('membership resolution requires the exact user and wedding pair', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $otherWedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()->for($user)->for($wedding)->create();
    WeddingMember::factory()->for($other)->for($otherWedding)->create();

    $resolver = app(ResolveWeddingMembership::class);
    expect($resolver->handle($user, $wedding)?->id)->toBe($membership->id)
        ->and($resolver->handle($user, $otherWedding))->toBeNull()
        ->and($resolver->handle($other, $wedding))->toBeNull();
});

test('discovered wedding policy protects the common resource', function (?string $role, ?string $status, bool $allowed) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => $status, 'onboarding_status' => 'incomplete']);
    if ($role !== null) {
        WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    }

    expect(Gate::getPolicyFor($wedding))->toBeInstanceOf(WeddingPolicy::class)
        ->and(Gate::forUser($user)->allows('view', $wedding))->toBe($allowed);

    $response = $this->actingAs($user)->get(route('weddings.show', $wedding));
    if ($allowed) {
        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    } else {
        $response->assertForbidden();
    }
})->with([
    'outsider' => [null, 'Planning', false],
    'owner' => ['owner', 'Planning', true],
    'cancelled owner' => ['owner', 'Cancelled', true],
    'planning member' => ['member', 'Planning', true],
    'in progress member' => ['member', 'In Progress', true],
    'completed member' => ['member', 'Completed', true],
    'null status member' => ['member', null, true],
    'legacy status member' => ['member', 'draft', true],
    'cancelled member' => ['member', 'Cancelled', false],
    'unsupported role' => ['guest', 'Planning', false],
]);

test('common resource binding excludes missing and soft deleted weddings', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $wedding->delete();

    $this->actingAs($user)->get(route('weddings.show', $wedding))->assertNotFound();
    $this->get(route('weddings.show', $wedding->id + 1))->assertNotFound();
});

test('wedding access uses the current relationship regardless of authentication entry and forged input', function (string $context, string $route) {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $memberWedding = Wedding::factory()->create(['status' => 'Planning']);
    $unrelatedWedding = Wedding::factory()->create(['status' => 'Planning']);
    WeddingMember::factory()->for($user)->for($memberWedding)->create();
    WeddingMember::factory()->for($other)->for($unrelatedWedding)->create();

    $this->actingAs($user);
    if ($context !== 'absent') {
        $this->withSession([
            'authentication_entry.'.$context => ['entry' => AuthenticationEntry::Member->value, 'user_id' => $user->id],
        ]);
    }

    $this->get(route($route, $memberWedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    $this->get(route($route, [
        'wedding' => $unrelatedWedding->id,
        'wedding_id' => $memberWedding->id,
        'user_id' => $other->id,
        'role' => 'member',
    ]))->assertForbidden();
})->with(['absent', 'pending', 'handoff'])->with(['invited-projects.show', 'weddings.show']);

test('member handoff preserves owner and member permissions for their respective weddings', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create(['status' => 'Planning']);
    $joined = Wedding::factory()->create(['status' => 'Planning']);
    $ownership = WeddingMember::factory()->for($user)->for($owned)->owner()->create();
    $membership = WeddingMember::factory()->for($user)->for($joined)->create();

    $this->actingAs($user)->withSession([
        'authentication_entry.handoff' => ['entry' => AuthenticationEntry::Member->value, 'user_id' => $user->id],
    ])->get(route('invited-projects.index'))->assertOk()
        ->assertSessionHas('authentication_entry.handoff.entry', 'member')
        ->assertInertia(fn (Assert $page) => $page
            ->has('invitedWeddings', 1)
            ->where('invitedWeddings.0.wedding.id', $joined->id));

    $this->get(route('invited-projects.show', $owned))->assertForbidden();
    $this->get(route('invited-projects.show', $joined))->assertOk();
    $this->get(route('weddings.show', $owned))->assertOk();
    $this->get(route('weddings.show', $joined))->assertOk();

    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
        ->assertSessionMissing('authentication_entry.handoff');

    $this->get(route('invited-projects.show', $owned))->assertForbidden();
    $this->get(route('invited-projects.show', $joined))->assertOk();
    $this->get(route('weddings.show', $owned))->assertOk();
    $this->get(route('weddings.show', $joined))->assertOk();

    $this->assertDatabaseHas('wedding_members', [
        'id' => $ownership->id, 'user_id' => $user->id, 'wedding_id' => $owned->id, 'role' => 'owner',
    ]);
    $this->assertDatabaseHas('wedding_members', [
        'id' => $membership->id, 'user_id' => $user->id, 'wedding_id' => $joined->id, 'role' => 'member',
    ]);
    $this->assertDatabaseCount('wedding_members', 2);
});
