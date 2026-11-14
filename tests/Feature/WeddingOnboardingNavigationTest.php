<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('onboarding edit prefills the exact persisted wedding beyond JavaScript safe integers with its cycle', function () {
    $user = User::factory()->create();
    $id = '9007199254740993';
    $wedding = Wedding::factory()->create(['id' => $id, 'onboarding_status' => 'incomplete',
        'wedding_name' => 'Keep Wedding', 'bride_name' => 'Keep Bride', 'groom_name' => 'Keep Groom',
        'wedding_date' => '2030-04-05', 'wedding_end_date' => '2030-04-06',
        'initial_guest_count' => 0, 'description' => 'Keep description',
        'venue' => 'Keep Venue', 'address' => 'Keep Address', 'city' => 'Jakarta']);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    $this->actingAs($user)->get(route('weddings.onboarding.edit', $id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('weddings/onboarding')
            ->where('weddingId', '9007199254740993')
            ->where('onboardingTarget', '/weddings/9007199254740993/onboarding')
            ->where('expectedCycle', '1')
            ->where('onboardingInput.wedding_name', 'Keep Wedding')
            ->where('onboardingInput.bride_name', 'Keep Bride')
            ->where('onboardingInput.groom_name', 'Keep Groom')
            ->where('onboardingInput.wedding_date', '2030-04-05')
            ->where('onboardingInput.wedding_end_date', '2030-04-06')
            ->where('onboardingInput.description', 'Keep description')
            ->where('onboardingInput.initial_guest_count', 0)
            ->where('onboardingInput.venue', 'Keep Venue')
            ->where('onboardingInput.address', 'Keep Address')
            ->where('onboardingInput.city', 'Jakarta')
            ->where('navigationContext', null));
});

test('new wedding onboarding starts with empty input and no persisted submit target', function () {
    $this->actingAs(User::factory()->create())->get(route('weddings.onboarding.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('weddings/onboarding')
            ->where('weddingId', null)->where('onboardingInput', [])->where('onboardingTarget', null)
            ->where('expectedCycle', null)
            ->where('navigationContext', null));
});
