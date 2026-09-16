<?php

use App\Actions\Weddings\ResolveWeddingMembership;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Gate;

test('resolves an owner and grants access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()
        ->for($user)
        ->for($wedding)
        ->owner()
        ->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership?->is($membership))->toBeTrue();
    expect($resolvedMembership?->role)->toBe('owner');
    expect(Gate::forUser($user)->allows('view', $wedding))->toBeTrue();
});

test('resolves a member and grants basic access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $membership = WeddingMember::factory()
        ->for($user)
        ->for($wedding)
        ->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership?->is($membership))->toBeTrue();
    expect($resolvedMembership?->role)->toBe('member');
    expect(Gate::forUser($user)->allows('view', $wedding))->toBeTrue();
});

test('does not resolve a non-member and denies access to the target wedding', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $resolvedMembership = app(ResolveWeddingMembership::class)->handle($user, $wedding);

    expect($resolvedMembership)->toBeNull();
    expect(Gate::forUser($user)->denies('view', $wedding))->toBeTrue();
});

test('resolves each wedding role independently for the same user', function () {
    $user = User::factory()->create();
    $ownedWedding = Wedding::factory()->create();
    $memberWedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($ownedWedding)->owner()->create();
    WeddingMember::factory()->for($user)->for($memberWedding)->create();

    $resolver = app(ResolveWeddingMembership::class);

    expect($resolver->handle($user, $ownedWedding)?->role)->toBe('owner');
    expect($resolver->handle($user, $memberWedding)?->role)->toBe('member');
    expect(Gate::forUser($user)->allows('view', $ownedWedding))->toBeTrue();
    expect(Gate::forUser($user)->allows('view', $memberWedding))->toBeTrue();
});
