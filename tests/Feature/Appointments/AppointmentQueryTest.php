<?php

use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\ListAppointmentCards;
use App\Actions\Appointments\UpdateAppointment;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('cards select ongoing then nearest upcoming from actual schedules and paginate units', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T03:30:00Z'));
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $past = Appointment::factory()->inGroup($group, 1)->create(['appointment_date' => '2027-01-14']);
    $ongoing = Appointment::factory()->inGroup($group, 2)->create();
    $future = Appointment::factory()->inGroup($group, 3)->create(['appointment_date' => '2027-01-16']);
    Appointment::factory()->count(16)->for($wedding)->create(['appointment_date' => '2027-02-01']);
    $list = app(ListAppointmentCards::class)->handle($user, $wedding, []);
    expect($list->total())->toBe(17)->and($list->count())->toBe(15)->and($list->items()[0]['representative']['id'])->toBe((string) $ongoing->id)->and($list->items()[0]['surviving_count'])->toBe(3);
    app(UpdateAppointment::class)->handle($user, $ongoing, ['appointment_date' => '2027-03-01']);
    $list = app(ListAppointmentCards::class)->handle($user, $wedding, []);
    expect($list->items()[0]['representative']['id'])->toBe((string) $future->id);
    $second = app(ListAppointmentCards::class)->handle($user, $wedding, ['page' => 2]);
    expect($second->total())->toBe(17)->and($second->count())->toBe(2);
});

test('all terminal group is history and a single survivor retains group identity', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T00:00:00Z'));
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 2)->cancelled()->create(['appointment_date' => '2027-01-20']);
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2020-01-01']);
    expect(app(ListAppointmentCards::class)->handle($user, $wedding, [])->total())->toBe(0);
    $history = app(ListAppointmentCards::class)->handle($user, $wedding, ['classification' => 'history']);
    expect($history->total())->toBe(2)->and($history->items()[0]['kind'])->toBe('recurring')->and($history->items()[0]['representative']['id'])->toBe((string) $child->id)->and($history->items()[0]['group_id'])->toBe((string) $group->id);
});

test('pagination ordering is deterministic and out of range pages preserve card total', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
    $rows = Appointment::factory()->count(16)->for($wedding)->create();
    $list = app(ListAppointmentCards::class);
    $first = $list->handle($user, $wedding, []);
    $second = $list->handle($user, $wedding, ['page' => 2]);
    expect(array_column(array_column($first->items(), 'representative'), 'id'))->toBe($rows->take(15)->map(fn ($row) => (string) $row->id)->all());
    expect($second->items()[0]['representative']['id'])->toBe((string) $rows->last()->id);
    $empty = $list->handle($user, $wedding, ['page' => 999]);
    expect($empty->total())->toBe(16)->and($empty->count())->toBe(0);
});

test('SQL card classification agrees with lifecycle at every Jakarta boundary', function (?string $time, ?int $duration, string $instant, string $expected) {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse($instant));
    $appointment = Appointment::factory()->for($wedding)->create(['start_time' => $time, 'duration' => $duration]);
    $classification = in_array($expected, ['completed', 'cancelled'], true) ? 'history' : 'active';
    $cards = app(ListAppointmentCards::class)->handle($user, $wedding, ['classification' => $classification]);
    expect($cards->total())->toBe(1)->and($cards->items()[0]['representative']['effective_status'])->toBe($expected);
})->with([
    [null, null, '2027-01-14T16:59:59Z', 'upcoming'], [null, null, '2027-01-14T17:00:00Z', 'ongoing'], [null, null, '2027-01-15T01:00:00Z', 'ongoing'], [null, null, '2027-01-15T17:00:00Z', 'completed'],
    ['10:00:00', null, '2027-01-15T02:59:59Z', 'upcoming'], ['10:00:00', null, '2027-01-15T03:00:00Z', 'ongoing'], ['10:00:00', null, '2027-01-15T17:00:00Z', 'completed'],
    ['23:30:00', 60, '2027-01-15T16:30:00Z', 'ongoing'], ['23:30:00', 60, '2027-01-15T17:29:59.999999Z', 'ongoing'], ['23:30:00', 60, '2027-01-15T17:30:00Z', 'completed'],
]);

test('last supported calendar day keeps its ongoing card despite an end beyond the SQL date range', function () {
    [$user,$wedding] = appointmentContext();
    $row = CreateAppointment::class;
    $appointment = app($row)->handle($user, $wedding, appointmentInput(['appointment_date' => '9999-12-31', 'start_time' => null, 'duration' => null]))->sole();
    $this->travelTo(CarbonImmutable::parse('9999-12-31T01:00:00+07:00'));
    $cards = app(ListAppointmentCards::class)->handle($user, $wedding, []);
    expect($cards->total())->toBe(1)->and($cards->items()[0]['representative']['effective_status'])->toBe('ongoing');
});
