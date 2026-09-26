<?php

use App\Actions\Weddings\ResolveWeddingMembership;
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
