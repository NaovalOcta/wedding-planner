<?php

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\WeddingMember;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});
test('management named routes authorize reads and preserve actor DTO privacy', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $this->get(route('weddings.guests.index', $w))->assertRedirect(route('login.owner'));
    $this->actingAs($o)->get(route('weddings.guests.index', $w))->assertOk()->assertInertia(fn (Assert $page) => $page->component('project/guest/guest-manage')->has('guests.data', 1)->where('permissions.manage', true)->where('guests.data.0.phone', $g->phone_normalized));
    $m = User::factory()->create();
    WeddingMember::factory()->for($m)->for($w)->create();
    $this->actingAs($m)->get(route('weddings.guests.show', [$w, $g]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('guests/show')->where('permissions.manage', false)->missing('guests.data.0.removal_reason')->where('guests.data.0.phone', fn ($phone) => str_contains($phone, '*')));
    $this->actingAs(User::factory()->create())->get(route('weddings.guests.index', $w))->assertForbidden();
});
test('strict correction rejects arbitrary fields and cross wedding guest without mutation', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    $this->actingAs($o)->patchJson(route('weddings.guests.name', [$w, $g]), ['expected_cycle' => '1', 'name' => 'Corrected', 'phone_number' => 'tampered'])->assertUnprocessable();
    $this->patchJson(route('weddings.guests.name', [$w, $g]), ['expected_cycle' => '1', 'name' => 'Corrected'])->assertOk();
    expect($g->fresh()->name)->toBe('Corrected');
    $other = Guest::factory()->create();
    $this->patchJson(route('weddings.guests.name', [$w, $other]), ['expected_cycle' => '1', 'name' => 'Foreign'])->assertNotFound();
    $m = User::factory()->create();
    WeddingMember::factory()->for($m)->for($w)->create();
    $this->actingAs($m)->patchJson(route('weddings.guests.name', [$w, $g]), ['expected_cycle' => '1', 'name' => 'Denied'])->assertForbidden();
});
test('settings override preview remove restore reissue have narrow explicit contracts', function () {
    [$o,$w] = guestRsvpContext();
    $g = Guest::factory()->verified()->for($w)->create();
    Rsvp::factory()->for($g)->create();
    $this->actingAs($o);
    $this->patchJson(route('weddings.rsvp-settings.update', $w), ['expected_cycle' => '1', 'max_pax_per_rsvp' => 3, 'capacity' => 20, 'rsvp_deadline_days_before' => 15])->assertOk();
    $this->patchJson(route('weddings.guests.override', [$w, $g]), ['expected_cycle' => '1', 'attendance_status' => 'hadir', 'pax_confirmed' => 3])->assertOk();
    $this->postJson(route('weddings.guests.preview', [$w, $g]), ['expected_cycle' => '1', 'reason_code' => 'DUPLICATE_ENTRY'])->assertOk()->assertJsonPath('message', 'Pendaftaran ini dibatalkan karena teridentifikasi sebagai duplikasi dari pendaftaran lainnya.');
    $this->postJson(route('weddings.guests.remove', [$w, $g]), ['expected_cycle' => '1', 'reason_code' => 'DUPLICATE_ENTRY', 'message' => 'free text'])->assertUnprocessable();
    $this->postJson(route('weddings.guests.remove', [$w, $g]), ['expected_cycle' => '1', 'reason_code' => 'DUPLICATE_ENTRY'])->assertOk();
    $this->postJson(route('weddings.guests.restore', [$w, $g]), ['expected_cycle' => '1'])->assertOk();
    $this->postJson(route('weddings.guests.reissue', [$w, $g]), ['expected_cycle' => '1'])->assertUnprocessable();
    $this->travel(24)->hours();
    $this->postJson(route('weddings.guests.reissue', [$w, $g]), ['expected_cycle' => '1'])->assertOk();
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
    $this->actingAs($o)->get(route('weddings.guests.show', [$w, $g, 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('guests.data', 1)->where('guests.data.0.id', (string) $g->id));
});

test('guest and rsvp identities are exact decimal strings in management projections', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['id' => '9007199254740993']);
    Rsvp::factory()->for($guest)->create(['id' => '9007199254740995']);

    $this->actingAs($owner)->get(route('weddings.guests.show', [$wedding, $guest]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('guests.data.0.id', '9007199254740993')
        ->where('guests.data.0.rsvp.id', '9007199254740995'));
    $this->patchJson(route('weddings.guests.name', [$wedding, '9007199254740993']), ['name' => 'Exact Guest', 'expected_cycle' => '1'])->assertOk();
    expect($guest->fresh()->name)->toBe('Exact Guest');
    $this->patchJson(route('weddings.guests.name', [$wedding, '9007199254740995']), ['name' => 'Wrong Identity', 'expected_cycle' => '1'])->assertNotFound();
});

test('management projection restricts contact details by membership role', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['relationship' => 'friend', 'email' => 'guest@example.test', 'notes' => 'private note']);
    $this->actingAs($owner)->get(route('weddings.guests.show', [$wedding, $guest]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('guests.data.0.relationship', 'friend')->where('guests.data.0.email', 'guest@example.test')->where('guests.data.0.notes', 'private note')->where('guests.data.0.rsvp', null));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.guests.show', [$wedding, $guest]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('guests.data.0.relationship', 'friend')->missing('guests.data.0.email')->missing('guests.data.0.notes')->where('guests.data.0.phone', fn ($phone) => str_contains($phone, '*')));
});

test('guest management rejects noncanonical identifiers without resolving another guest', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $this->actingAs($owner);
    foreach (['0'.$guest->id, '0', '18446744073709551616'] as $identifier) {
        $this->get('/weddings/'.$wedding->id.'/guests/'.$identifier)->assertNotFound();
    }
});

test('guest management rejects identifiers above the signed php integer limit', function () {
    [$owner, $wedding] = guestRsvpContext();
    $path = '/weddings/'.$wedding->id.'/guests/9223372036854775808';
    expect(fn () => app('router')->getRoutes()->match(Request::create($path, 'GET')))
        ->toThrow(NotFoundHttpException::class);
    $this->actingAs($owner)->get($path)->assertNotFound();
});

test('management exposes scoped named route templates for exact guest identifiers', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->actingAs($owner)->get(route('weddings.guests.index', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('guestRouteTemplates.show', route('weddings.guests.show', [$wedding, '__GUEST__'], false))
            ->where('guestRouteTemplates.override', route('weddings.guests.override', [$wedding, '__GUEST__'], false)));
});

test('guest correction requires the original cycle and rejects stale writes without mutation', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original']);
    $url = route('weddings.guests.name', [$wedding, $guest]);
    $this->actingAs($owner)->patchJson($url, ['name' => 'First', 'expected_cycle' => '1'])->assertOk();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $this->patchJson($url, ['name' => 'Stale', 'expected_cycle' => '1'])->assertStatus(409);
    expect($guest->fresh()->name)->toBe('First');
    $this->patchJson($url, ['name' => 'No cycle'])->assertUnprocessable();
    expect($guest->fresh()->name)->toBe('First');
});

test('stale cycle rejects all guest management operations before mutation', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    Rsvp::factory()->for($guest)->create();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $this->actingAs($owner);
    $this->patchJson(route('weddings.rsvp-settings.update', $wedding), ['expected_cycle' => '1', 'max_pax_per_rsvp' => 3, 'capacity' => 0, 'rsvp_deadline_days_before' => 15])->assertStatus(409);
    $this->patchJson(route('weddings.guests.override', [$wedding, $guest]), ['expected_cycle' => '1', 'attendance_status' => 'hadir', 'pax_confirmed' => 1])->assertStatus(409);
    foreach (['preview', 'remove'] as $operation) {
        $this->postJson(route('weddings.guests.'.$operation, [$wedding, $guest]), ['expected_cycle' => '1', 'reason_code' => 'DUPLICATE_ENTRY'])->assertStatus(409);
    }
    foreach (['restore', 'reissue'] as $operation) {
        $this->postJson(route('weddings.guests.'.$operation, [$wedding, $guest]), ['expected_cycle' => '1'])->assertStatus(409);
    }
    expect($guest->fresh()->removed_at)->toBeNull();
});

test('guest management renders the exact planning cycle used by mutation forms', function () {
    [$owner, $wedding] = guestRsvpContext();
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '9007199254740993']);
    $this->actingAs($owner)->get(route('weddings.guests.index', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('planningCycleVersion', '9007199254740993'));
});

test('stale guest inertia writes redirect with a cycle error and no mutation', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original']);
    DB::table('weddings')->where('id', $wedding->id)->update(['planning_cycle_version' => '2']);
    $this->actingAs($owner)->patch(route('weddings.guests.name', [$wedding, $guest]), ['name' => 'Stale', 'expected_cycle' => '1'], ['X-Inertia' => 'true'])
        ->assertRedirect(route('weddings.guests.show', [$wedding, $guest]))->assertSessionHasErrors('expected_cycle');
    expect($guest->fresh()->name)->toBe('Original');
});

test('guest capabilities reflect current owner eligibility and member read only access', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $this->actingAs($owner)->get(route('weddings.guests.show', [$wedding, $guest]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.capabilities.view', true)
            ->where('permissions.capabilities.updateSettings', true)->where('permissions.capabilities.export', true)
            ->where('guests.data.0.capabilities.correctName', true)->where('guests.data.0.capabilities.overrideRsvp', false)
            ->where('guests.data.0.capabilities.remove', true)->where('guests.data.0.capabilities.restore', false));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.guests.show', [$wedding, $guest]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.capabilities.view', true)
            ->where('permissions.capabilities.updateSettings', false)->where('guests.data.0.capabilities.correctName', false)
            ->where('guests.data.0.capabilities.remove', false));
    $wedding->update(['status' => 'Completed']);
    $this->actingAs($owner)->get(route('weddings.guests.show', [$wedding, $guest]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.capabilities.updateSettings', false)->where('guests.data.0.capabilities.correctName', false));
});

test('invalid guest inertia input returns to scoped guest index with field errors', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $this->actingAs($owner)->patch(route('weddings.guests.name', [$wedding, $guest]), ['name' => '', 'expected_cycle' => '1'], ['X-Inertia' => 'true'])
        ->assertRedirect(route('weddings.guests.show', [$wedding, $guest]))->assertSessionHasErrors('name');
});

test('guest writes require exact cycle from request body rather than query or trimmed input', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original']);
    $url = route('weddings.guests.name', [$wedding, $guest]);
    $this->actingAs($owner)->patchJson($url.'?expected_cycle=1', ['name' => 'Query'])->assertUnprocessable();
    $this->patchJson($url, ['name' => 'Whitespace', 'expected_cycle' => ' 1 '])->assertUnprocessable();
    expect($guest->fresh()->name)->toBe('Original');
});

test('guest mutation return context uses an allowlist and never redirects outside the wedding', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $url = route('weddings.guests.name', [$wedding, $guest]);
    $this->actingAs($owner)->patch($url.'?return_to=guests&state=removed', ['name' => 'First', 'expected_cycle' => '1'])
        ->assertRedirect(route('weddings.guests.index', ['wedding' => $wedding, 'state' => 'removed']));
    $this->patch($url.'?return_to=https%3A%2F%2Fevil.example', ['name' => 'Second', 'expected_cycle' => '1'])
        ->assertRedirect(route('weddings.guests.index', $wedding));
});
test('guest pages serialize the wedding identifier as a decimal string', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->actingAs($owner)->get(route('weddings.guests.index', $wedding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('weddingId', (string) $wedding->id));
});

test('reconfirmation capabilities close at the wedding start cutoff', function () {
    [$owner, $wedding] = guestRsvpContext();
    $removed = Guest::factory()->verified()->for($wedding)->create(['removed_at' => now()]);
    $this->travelTo(now()->parse('2026-11-30 00:01:00', 'Asia/Jakarta'));
    $this->actingAs($owner)->get(route('weddings.guests.show', [$wedding, $removed]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('guests.data.0.capabilities.restore', false));
});

test('removal preview rejects guests already removed', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['removed_at' => now()]);
    $this->actingAs($owner)->postJson(route('weddings.guests.preview', [$wedding, $guest]), ['expected_cycle' => '1', 'reason_code' => 'DUPLICATE_ENTRY'])->assertUnprocessable();
});

test('revoked guest member cannot read the wedding guest projection', function () {
    [$owner, $wedding] = guestRsvpContext();
    $member = User::factory()->create();
    $membership = WeddingMember::factory()->for($member)->for($wedding)->create();
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Private Guest']);
    $this->actingAs($member)->get(route('weddings.guests.index', $wedding))->assertOk();
    $membership->delete();
    $this->get(route('weddings.guests.index', $wedding))->assertForbidden()->assertDontSee('Private Guest');
});

test('guest management csrf failure does not mutate data', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original']);
    $this->actingAs($owner);
    app()->instance('env', 'local');
    try {
        $this->patchJson(route('weddings.guests.name', [$wedding, $guest]), ['name' => 'Changed', 'expected_cycle' => '1'])->assertStatus(419);
    } finally {
        app()->instance('env', 'testing');
    }
    expect($guest->fresh()->name)->toBe('Original');
});

test('guest mutation failure returns generic unavailable without committing', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Original']);
    $event = 'eloquent.saving: '.Guest::class;
    app('events')->listen($event, function (): never {
        throw new RuntimeException('Private Guest failure');
    });
    try {
        $response = $this->actingAs($owner)->patchJson(route('weddings.guests.name', [$wedding, $guest]), ['name' => 'Changed', 'expected_cycle' => '1']);
        $response->assertServiceUnavailable()->assertDontSee('Private Guest failure');
    } finally {
        app('events')->forget($event);
    }
    expect($guest->fresh()->name)->toBe('Original');
});

test('guest routes reject wedding identifiers outside supported integer range', function () {
    $path = '/weddings/9223372036854775808/guests';
    expect(fn () => app('router')->getRoutes()->match(Request::create($path, 'GET')))
        ->toThrow(NotFoundHttpException::class);
});

test('rsvp management listing is scoped and role projected', function () {
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create(['email' => 'secret@example.test', 'notes' => 'private notes']);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    $this->get(route('weddings.rsvps.index', $wedding))->assertRedirect(route('login.owner'));
    $this->actingAs($owner)->get(route('weddings.rsvps.index', $wedding))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('project/rsvp/rsvp-manage')
        ->where('weddingId', (string) $wedding->id)
        ->has('rsvps.data', 1)
        ->where('rsvps.data.0.guest_name', $guest->name)
        ->where('rsvps.data.0.attendance_status', 'hadir')
        ->where('rsvps.data.0.capabilities.overrideRsvp', true));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.rsvps.index', $wedding))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('project/rsvp/rsvp-manage')
        ->where('weddingId', (string) $wedding->id)
        ->missing('rsvps.data.0.email')
        ->where('rsvps.data.0.phone', fn ($phone) => str_contains((string) $phone, '*')));
    $this->actingAs(User::factory()->create())->get(route('weddings.rsvps.index', $wedding))->assertForbidden();
});

test('rsvp management excludes guests without responses and preserves exact guest identity', function () {
    [$owner, $wedding] = guestRsvpContext();
    Guest::factory()->verified()->for($wedding)->create(['name' => 'No Response']);
    $with = Guest::factory()->verified()->for($wedding)->create(['name' => 'Has Response', 'id' => '9007199254740993', 'phone_number' => '+6281234567891', 'phone_normalized' => '+6281234567891']);
    Rsvp::factory()->for($with)->create(['id' => '9007199254740995', 'attendance_status' => 'tidak_hadir', 'pax_confirmed' => 0]);
    $this->actingAs($owner)->get(route('weddings.rsvps.index', $wedding))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('rsvps.data', 1)
        ->where('rsvps.data.0.guest_id', '9007199254740993')
        ->where('rsvps.data.0.rsvp_id', '9007199254740995')
        ->where('rsvps.data.0.attendance_status', 'tidak_hadir')
        ->where('rsvps.data.0.pax_confirmed', 0));
});

test('rsvp settings page renders aggregate settings and never leaks the plaintext link', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->get(route('weddings.rsvp-settings.show', $wedding))->assertRedirect(route('login.owner'));
    $ownerResponse = $this->actingAs($owner)->get(route('weddings.rsvp-settings.show', $wedding));
    $ownerResponse->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('project/rsvp/rsvp-setting')
        ->where('weddingId', (string) $wedding->id)
        ->where('planningCycleVersion', '1')
        ->where('invitation.state', 'active')
        ->where('settings.capacity', 0)
        ->where('permissions.capabilities.updateSettings', true)
        ->missing('invitation.token')
        ->missing('invitation.url'));
    expect(json_encode($ownerResponse->inertiaProps()))->not->toContain('guest-invitations.show');
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.rsvp-settings.show', $wedding))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('project/rsvp/rsvp-setting')
        ->where('invitation', null)
        ->where('permissions.manage', false)
        ->where('permissions.capabilities.updateSettings', false)
        ->where('permissions.capabilities.copyLink', false));
    $this->actingAs(User::factory()->create())->get(route('weddings.rsvp-settings.show', $wedding))->assertForbidden();
});

test('rsvp settings page exposes the aggregate settings and invitation template URLs for exact ids', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->actingAs($owner)->get(route('weddings.rsvp-settings.show', $wedding))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('invitationTemplates.copy', route('weddings.guest-invitation.copy', $wedding, false))
        ->where('invitationTemplates.regenerate', route('weddings.guest-invitation.regenerate', $wedding, false))
        ->where('updateSettingsTemplate', route('weddings.rsvp-settings.update', $wedding, false)));
});

test('bulk remove capability is exposed to manageable owners and hidden from members', function () {
    [$owner, $wedding] = guestRsvpContext();
    $this->actingAs($owner)->get(route('weddings.guests.index', $wedding))->assertInertia(fn (Assert $page) => $page->where('permissions.capabilities.bulkRemove', true));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);
    $this->actingAs($member)->get(route('weddings.guests.index', $wedding))->assertInertia(fn (Assert $page) => $page->where('permissions.capabilities.bulkRemove', false));
});
