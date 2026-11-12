<?php

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});
test('management named routes authorize reads and preserve actor DTO privacy', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $this->get(route('weddings.guests.index', $w))->assertRedirect(route('login.owner'));
    $this->actingAs($o)->get(route('weddings.guests.index', $w))->assertOk()->assertInertia(fn (Assert $page) => $page->component('guests/index')->has('guests.data', 1)->where('permissions.manage', true)->where('guests.data.0.phone', $g->phone_normalized));
    $m = User::factory()->create();
    WeddingMember::factory()->for($m)->for($w)->create();
    $this->actingAs($m)->get(route('weddings.guests.show', [$w, $g]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('guests/show')->where('permissions.manage', false)->missing('guests.data.0.removal_reason')->where('guests.data.0.phone', fn ($phone) => str_contains($phone, '*')));
    $this->actingAs(User::factory()->create())->get(route('weddings.guests.index', $w))->assertForbidden();
});
test('strict correction rejects arbitrary fields and cross wedding guest without mutation', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $this->actingAs($o)->patchJson(route('weddings.guests.name', [$w, $g]), ['name' => 'Corrected', 'phone_number' => 'tampered'])->assertUnprocessable();
    $this->patchJson(route('weddings.guests.name', [$w, $g]), ['name' => 'Corrected'])->assertOk();
    expect($g->fresh()->name)->toBe('Corrected');
    $other = Guest::factory()->create();
    $this->patchJson(route('weddings.guests.name', [$w, $other]), ['name' => 'Foreign'])->assertNotFound();
    $m = User::factory()->create();
    WeddingMember::factory()->for($m)->for($w)->create();
    $this->actingAs($m)->patchJson(route('weddings.guests.name', [$w, $g]), ['name' => 'Denied'])->assertForbidden();
});
test('settings override preview remove restore reissue have narrow explicit contracts', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    Rsvp::factory()->for($g)->create();
    $this->actingAs($o);
    $this->patchJson(route('weddings.guests.capacity', $w), ['max_pax_per_rsvp' => 3, 'capacity_enabled' => true, 'capacity' => 20])->assertOk();
    $this->patchJson(route('weddings.guests.override', [$w, $g]), ['attendance_status' => 'hadir', 'pax_confirmed' => 3])->assertOk();
    $this->postJson(route('weddings.guests.preview', [$w, $g]), ['reason_code' => 'DUPLICATE_ENTRY'])->assertOk()->assertJsonPath('message', 'Pendaftaran ini dibatalkan karena teridentifikasi sebagai duplikasi dari pendaftaran lainnya.');
    $this->postJson(route('weddings.guests.remove', [$w, $g]), ['reason_code' => 'DUPLICATE_ENTRY', 'message' => 'free text'])->assertUnprocessable();
    $this->postJson(route('weddings.guests.remove', [$w, $g]), ['reason_code' => 'DUPLICATE_ENTRY'])->assertOk();
    $this->postJson(route('weddings.guests.restore', [$w, $g]), [])->assertOk();
    $this->postJson(route('weddings.guests.reissue', [$w, $g]), [])->assertUnprocessable();
    $this->travel(24)->hours();
    $this->postJson(route('weddings.guests.reissue', [$w, $g]), [])->assertOk();
});
test('management filters reject injection and unsupported actions are absent', function () {
    [$o,$w] = guestRsvpContext();
    $this->actingAs($o);
    $this->getJson(route('weddings.guests.index', [$w, 'sort' => 'name; DROP TABLE guests']))->assertUnprocessable();
    $this->getJson(route('weddings.guests.index', [$w, 'per_page' => 101]))->assertUnprocessable();
    $this->post(route('weddings.guests.index', $w), [])->assertStatus(405);
    $g = Guest::factory()->for($w)->create();
    $this->delete(route('weddings.guests.show', [$w, $g]))->assertStatus(405);
});

test('detail pagination cannot hide the requested Guest or break the page contract', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $this->actingAs($o)->get(route('weddings.guests.show', [$w, $g, 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.id', $g->id));
});
