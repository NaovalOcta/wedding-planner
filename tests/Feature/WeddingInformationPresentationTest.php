<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('wedding information exposes only editable information and contextual update permission', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_date' => '2027-01-01',
        'wedding_end_date' => '2027-01-02',
        'description' => null,
        'initial_guest_count' => 0,
    ]);
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    $before = $wedding->fresh()->getRawOriginal();

    $this->actingAs($user)->get(route('weddings.information.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('weddings/information', true)
            ->has('wedding', 11)
            ->where('wedding.id', $wedding->id)
            ->where('wedding.wedding_name', $wedding->wedding_name)
            ->where('wedding.bride_name', $wedding->bride_name)
            ->where('wedding.groom_name', $wedding->groom_name)
            ->where('wedding.wedding_date', '2027-01-01')
            ->where('wedding.wedding_end_date', '2027-01-02')
            ->where('wedding.venue', $wedding->venue)
            ->where('wedding.city', $wedding->city)
            ->where('wedding.address', $wedding->address)
            ->where('wedding.description', null)
            ->where('wedding.initial_guest_count', 0)
            ->where('permissions.update', $role === 'owner'));

    expect($wedding->fresh()->getRawOriginal())->toBe($before);
    expect(WeddingMember::query()->count())->toBe(1);
})->with(['owner', 'member']);

test('wedding information denies an outsider even when they own another wedding', function () {
    $outsider = User::factory()->create();
    WeddingMember::factory()->owner()->for($outsider)->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($outsider)->get(route('weddings.information.show', $wedding))->assertForbidden();
});

test('wedding information preserves owner readiness routing', function (string $readiness) {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => $readiness]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();

    $response = $this->actingAs($owner)->get(route('weddings.information.show', $wedding));

    if ($readiness === 'incomplete') {
        $response->assertRedirect(route('weddings.onboarding.edit', $wedding));
    } else {
        $response->assertStatus(409);
    }
})->with(['incomplete', 'not_started']);

test('cancelled wedding information is read only for its owner and denied to members', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))
        ->assertInertia(fn (Assert $page) => $page->where('permissions.update', false));
    $this->actingAs($member)->get(route('weddings.information.show', $wedding))->assertForbidden();
});

test('wedding information requires authentication and verification', function () {
    $wedding = Wedding::factory()->create();

    $this->get(route('weddings.information.show', $wedding))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('weddings.information.show', $wedding))->assertRedirect(route('verification.notice'));
});

test('wedding information does not resolve a deleted wedding', function () {
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $wedding->delete();

    $this->actingAs($owner)->get(route('weddings.information.show', $wedding))->assertNotFound();
});
