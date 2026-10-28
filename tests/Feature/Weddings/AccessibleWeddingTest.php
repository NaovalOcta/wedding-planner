<?php

use App\Actions\Weddings\ListAccessibleWeddings;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('returns every Wedding accessible through the authenticated user contextual memberships', function () {
    $user = User::factory()->create();
    $ownedWedding = Wedding::factory()->create(['wedding_name' => 'Owned Wedding']);
    $memberWedding = Wedding::factory()->create(['wedding_name' => 'Member Wedding']);
    $secondMemberWedding = Wedding::factory()->create(['wedding_name' => 'Second Member Wedding']);
    $unrelatedWedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($ownedWedding)->create();
    WeddingMember::factory()->for($user)->for($memberWedding)->create();
    WeddingMember::factory()->for($user)->for($secondMemberWedding)->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->where('navigationRecovery', true)->missing('accessibleWeddings'));
    $list = app(ListAccessibleWeddings::class)->handle($user);
    expect($list)->toHaveCount(3);
    expect(array_column($list, 'role'))->toBe(['owner', 'member', 'member']);
    expect(array_column(array_column($list, 'wedding'), 'id'))->toBe([$ownedWedding->id, $memberWedding->id, $secondMemberWedding->id]);
    expect($list[0]['wedding']['weddingName'])->toBe('Owned Wedding');

    expect($unrelatedWedding->id)->not->toBe($ownedWedding->id);
});

test('keeps direct Wedding access independently protected for a non-member', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($user)
        ->get(route('weddings.show', $wedding))
        ->assertForbidden();

});

test('includes status in accessible weddings payload including for cancelled weddings', function () {
    $user = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning']);
    $cancelledWedding = Wedding::factory()->create(['status' => 'Cancelled']);

    WeddingMember::factory()->owner()->for($user)->for($activeWedding)->create();
    WeddingMember::factory()->for($user)->for($cancelledWedding)->create();

    $list = app(ListAccessibleWeddings::class)->handle($user);
    expect($list)->toHaveCount(2);
    expect(array_column(array_column($list, 'wedding'), 'status'))->toBe(['Planning', 'Cancelled']);
});

test('excludes soft-deleted weddings from accessible weddings list', function () {
    $user = User::factory()->create();
    $activeWedding = Wedding::factory()->create(['status' => 'Planning']);
    $softDeletedWedding = Wedding::factory()->create(['status' => 'Cancelled']);

    WeddingMember::factory()->owner()->for($user)->for($activeWedding)->create();
    $deletedMembership = WeddingMember::factory()->for($user)->for($softDeletedWedding)->create();

    $softDeletedWedding->delete();

    $list = app(ListAccessibleWeddings::class)->handle($user);
    expect($list)->toHaveCount(1);
    expect($list[0]['wedding']['id'])->toBe($activeWedding->id);

    $this->assertDatabaseHas('wedding_members', [
        'id' => $deletedMembership->id,
    ]);
});
