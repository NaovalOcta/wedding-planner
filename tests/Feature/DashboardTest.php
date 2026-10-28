<?php

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('invitedWeddings'));
});

test('dashboard preserves owner handoff until the authorized wedding consumer', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['onboarding_status' => 'completed']);
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $handoff = ['entry' => 'owner', 'user_id' => $user->id];

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => $handoff])
        ->get(route('dashboard'))->assertRedirect(route('weddings.show', $wedding))
        ->assertSessionHas('authentication_entry.handoff', $handoff);

    $this->get(route('weddings.show', $wedding))->assertOk()
        ->assertSessionMissing('authentication_entry.handoff');

    $this->get(route('dashboard'))->assertOk();
});

test('dashboard rejects a member handoff bound to another identity', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => ['entry' => 'member', 'user_id' => $other->id]])
        ->get(route('dashboard'))->assertOk()->assertSessionMissing('authentication_entry.handoff');
});

test('member authentication retains handoff until the invited projects consumer', function () {
    $user = User::factory()->create();
    $this->get(route('login.member'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'))->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'))
        ->assertSessionHas('authentication_entry.handoff.entry', 'member');
    $this->get(route('invited-projects.index'))->assertOk()
        ->assertSessionMissing('authentication_entry.handoff');
    $this->get(route('dashboard'))->assertRedirect(route('invited-projects.index'));
});

test('dashboard compatibility navigation requires authentication', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertRedirect('/admin/dashboard');
});

test('manage project resolves the existing component', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.manage_project'))
        ->assertInertia(fn (Assert $page) => $page->component('wedding_projects/manage-project'));
});

test('unauthorized wedding access preserves a valid handoff', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();

    $this->actingAs($user)->withSession(['authentication_entry.handoff' => [
        'entry' => 'owner', 'user_id' => $user->id,
    ]])->get(route('weddings.show', $wedding))->assertForbidden()
        ->assertSessionHas('authentication_entry.handoff.entry', 'owner');
});
