<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('onboarding submits to the exact persisted wedding beyond JavaScript safe integers', function () {
    $user = User::factory()->create();
    $id = '9007199254740993';
    $wedding = Wedding::factory()->create(['id' => $id, 'onboarding_status' => 'incomplete']);
    WeddingMember::factory()->for($user)->for($wedding)->owner()->create();

    $this->actingAs($user)->get(route('weddings.onboarding.edit', $id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('weddings/onboarding')
            ->where('onboardingInput', [])
            ->where('onboardingTarget', '/weddings/9007199254740993/onboarding')
            ->where('navigationContext', null));
});

test('new wedding onboarding starts with empty input and no persisted submit target', function () {
    $this->actingAs(User::factory()->create())->get(route('weddings.onboarding.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('weddings/onboarding')
            ->where('weddingId', null)->where('onboardingInput', [])->where('onboardingTarget', null)
            ->where('navigationContext', null));
});
