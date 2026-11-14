<?php

use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('mutation table query context stays separate from allowlisted appointment body', function () {
    [$user, $wedding] = appointmentContext();
    $query = ['wedding' => $wedding, 'q' => 'Consultation', 'status' => 'upcoming', 'sort' => 'title', 'direction' => 'desc'];
    $response = $this->actingAs($user)->post(route('weddings.appointments.store', $query), appointmentInput());
    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('weddings.appointments.show', [...$query, 'appointment' => Appointment::query()->sole()]));
    $appointment = Appointment::query()->sole();
    $this->patch(route('weddings.appointments.update', [...$query, 'appointment' => $appointment]), ['expected_cycle' => '1', 'title' => 'Updated'])
        ->assertRedirect(route('weddings.appointments.show', [...$query, 'appointment' => $appointment]));
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'title' => 'Updated']);
    $this->postJson(route('weddings.appointments.store', $query), appointmentInput(['status' => 'upcoming']))->assertUnprocessable()->assertJsonValidationErrors('status');
});

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

beforeEach(function () {
    $this->withoutVite();
});

test('HTTP standalone CRUD exposes authorized deletion reference and server reminder metadata', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    $response = $this->actingAs($user)->post(route('weddings.appointments.store', $wedding), appointmentInput(['reminder_preset' => 'at_start', 'reminder_expired' => false]));
    $appointment = Appointment::query()->sole();
    $response->assertRedirect(route('weddings.appointments.show', [$wedding, $appointment]))->assertInertiaFlash('appointment_reminders.0.expired', true);
    $this->get(route('weddings.appointments.show', [$wedding, $appointment]))->assertInertia(fn (Assert $p) => $p->component('appointments/show', false)->where('appointment.kind', 'standalone')->where('appointment.recurrence_group_id', null)->where('appointment.reminder.expired', true)->missing('appointment.wedding_id'));
    $this->patch(route('weddings.appointments.update', [$wedding, $appointment]), ['expected_cycle' => '1', 'title' => 'Changed'])->assertRedirect();
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'title' => 'Changed']);
    $this->post(route('weddings.appointments.cancel', [$wedding, $appointment]), ['expected_cycle' => '1'])->assertRedirect();
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'is_cancelled' => true]);
    $this->delete(route('weddings.appointments.destroy', [$wedding, $appointment]), ['expected_cycle' => '1'])->assertRedirect(route('weddings.appointments.index', $wedding));
    $this->assertModelMissing($appointment);
});

test('recurrence store returns all occurrence assessments and explicit group delete contract', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-16T00:00:00Z'));
    $response = $this->actingAs($user)->post(route('weddings.appointments.store', $wedding), appointmentInput(['reminder_preset' => 'at_start', 'recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']));
    $group = RecurrenceGroup::query()->sole();
    $child = $group->appointments()->orderBy('id')->firstOrFail();
    $response->assertRedirect(route('weddings.recurrence-groups.show', [$wedding, $group]))->assertInertiaFlash('appointment_reminders.0.expired', true)->assertInertiaFlash('appointment_reminders.1.expired', false);
    $this->get(route('weddings.appointments.show', [$wedding, $child]))->assertInertia(fn (Assert $p) => $p->component('appointments/show', false)->where('appointment.kind', 'recurring')->where('appointment.recurrence_group_id', (string) $group->id)->where('appointment.permissions.delete_individual', false)->where('appointment.permissions.delete_group', true));
    $this->deleteJson(route('weddings.appointments.destroy', [$wedding, $child]), ['expected_cycle' => '1'])->assertUnprocessable()->assertJsonValidationErrors('appointment');
    $this->get(route('weddings.recurrence-groups.show', [$wedding, $group]))->assertInertia(fn (Assert $p) => $p->component('appointments/group-show', false)->has('group.occurrences', 3)->where('group.requested_count', 3));
    $this->get(route('weddings.appointments.index', $wedding))->assertInertia(fn (Assert $p) => $p->component('appointments/index', false)->where('appointments.meta.total', 1)->has('appointments.data', 1));
    $this->delete(route('weddings.recurrence-groups.destroy', [$wedding, $group]), ['expected_cycle' => '1'])->assertRedirect();
    $this->assertDatabaseCount('appointments', 0);
    $this->assertModelMissing($group);
});

test('HTTP scopes guests contextual members foreign entities inactive and unverified users', function () {
    [$owner,$wedding] = appointmentContext();
    $child = Appointment::factory()->for($wedding)->create();
    $this->get(route('weddings.appointments.index', $wedding))->assertRedirect(route('login.owner'));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.appointments.index', $wedding))->assertOk();
    $this->postJson(route('weddings.appointments.store', $wedding), appointmentInput())->assertForbidden();
    $foreign = Appointment::factory()->create();
    $this->actingAs($owner)->get(route('weddings.appointments.show', [$wedding, $foreign]))->assertNotFound();
    $foreignGroup = RecurrenceGroup::factory()->create();
    $this->deleteJson(route('weddings.recurrence-groups.destroy', [$wedding, $foreignGroup]), ['expected_cycle' => '1'])->assertNotFound();
    $this->actingAs(User::factory()->unverified()->create())->get(route('weddings.appointments.index', $wedding))->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->deactivatedAt(now()->subDay())->create())->get(route('weddings.appointments.index', $wedding))->assertRedirect(route('account.reactivate.show'));
});

test('HTTP validation errors expose no foreign payload and query errors use canonical redirects', function () {
    [$user,$wedding] = appointmentContext();
    $this->actingAs($user)->postJson(route('weddings.appointments.store', $wedding), ['expected_cycle' => '1'])->assertUnprocessable()->assertJsonValidationErrors(['title', 'location', 'appointment_date']);
    $this->getJson(route('weddings.appointments.index', ['wedding' => $wedding, 'per_page' => 999]))->assertUnprocessable()->assertJsonValidationErrors('per_page');
    $this->from(route('weddings.appointments.index', $wedding))->get(route('weddings.appointments.index', ['wedding' => $wedding, 'classification' => 'invalid']))->assertSessionHasErrors('classification')->assertRedirect(route('weddings.appointments.index', $wedding));
});

test('unexpected persistence failure returns sanitized truthful errors and rolls back all rows', function () {
    [$user,$wedding] = appointmentContext();
    Appointment::creating(function () {
        throw new RuntimeException('private SQL fixture detail');
    });
    try {
        $response = $this->actingAs($user)->postJson(route('weddings.appointments.store', $wedding), appointmentInput());
        $response->assertUnprocessable()->assertJsonValidationErrors('appointment');
        expect($response->getContent())->not->toContain('private SQL fixture detail');
    } finally {
        Appointment::flushEventListeners();
    }
    $this->assertDatabaseCount('appointments', 0);
});

test('optional Vendor selector is bounded scoped and serialized explicitly for Members', function () {
    [$owner,$wedding] = appointmentContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Scoped consultation vendor']);
    WeddingVendor::factory()->create(['vendor_name' => 'Foreign consultation vendor']);
    $url = route('weddings.appointments.index', $wedding);
    $initial = $this->actingAs($member)->get($url);
    $initial->assertInertia(fn (Assert $p) => $p->component('appointments/index', false)->missing('vendorSelector'));
    $response = $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $initial->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'appointments/index', 'X-Inertia-Partial-Data' => 'vendorSelector']);
    $response->assertJsonCount(1, 'props.vendorSelector.data')->assertJsonPath('props.vendorSelector.meta.total', 1);
    expect(array_keys($response->json('props.vendorSelector.data.0')))->toBe(['id', 'vendor_name', 'budget_category', 'booking_status', 'priority']);
});

test('following History pagination preserves classification and page size', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
    Appointment::factory()->count(31)->for($wedding)->create(['appointment_date' => '2020-01-01']);
    $response = $this->actingAs($user)->get(route('weddings.appointments.index', ['wedding' => $wedding, 'classification' => 'history', 'per_page' => 30]));
    $next = collect($response->viewData('page')['props']['appointments']['links'])->last()['url'];
    $this->get($next)->assertInertia(fn (Assert $p) => $p->component('appointments/index', false)->where('appointments.meta.total', 31)->where('appointments.meta.per_page', 30)->has('appointments.data', 1)->where('filters.classification', 'history'));
});
