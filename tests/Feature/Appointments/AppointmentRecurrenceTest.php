<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Models\Appointment;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('disabled recurrence produces one standalone with zero or omitted count', function (array $config) {
    [$user,$wedding] = appointmentContext();
    $rows = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput($config));
    expect($rows)->toHaveCount(1)->and($rows->sole()->recurrence_group_id)->toBeNull()->and($rows->sole()->recurrence_sequence)->toBeNull();
    $this->assertDatabaseCount('recurrence_groups', 0);
})->with([[['recurrence_enabled' => false]], [['recurrence_enabled' => false, 'recurrence_count' => 0, 'recurrence_interval' => 5, 'recurrence_unit' => 'month']]]);

test('enabled recurrence generates exactly the requested total with stable metadata', function (int $count) {
    [$user,$wedding] = appointmentContext();
    $rows = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['recurrence_enabled' => true, 'recurrence_count' => $count, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']));
    expect($rows)->toHaveCount($count)->and($rows->pluck('recurrence_sequence')->all())->toBe(range(1, $count));
    $group = $rows->first()->recurrenceGroup;
    expect($group->recurrence_count)->toBe($count)->and($group->anchor_date->format('Y-m-d'))->toBe('2027-01-15');
    $snapshot = $rows->last()->getAttributes();
    app(UpdateAppointment::class)->handle($user, $rows->first(), ['appointment_date' => '2026-01-01']);
    app(CancelAppointment::class)->handle($user, $rows->first());
    expect($rows->last()->fresh()->getAttributes())->toBe($snapshot)->and($group->fresh()->recurrence_count)->toBe($count);
})->with([2, 30]);

test('monthly generation clamps from original anchor and a later conflict rolls back the batch', function () {
    [$user,$wedding] = appointmentContext();
    $input = appointmentInput(['appointment_date' => '2028-01-31', 'recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'month']);
    $existing = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['appointment_date' => '2028-03-31']))->sole();
    expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, $input))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('appointments', 1);
    $this->assertDatabaseCount('recurrence_groups', 0);
    $existing->delete();
    $rows = app(CreateAppointment::class)->handle($user, $wedding, $input);
    expect($rows->map(fn ($a) => $a->appointment_date->format('Y-m-d'))->all())->toBe(['2028-01-31', '2028-02-29', '2028-03-31']);
});

test('middle save failure leaves neither partial occurrences nor group', function () {
    [$user,$wedding] = appointmentContext();
    $count = 0;
    Appointment::creating(function () use (&$count) {
        return ++$count !== 2;
    });
    try {
        expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['recurrence_enabled' => true, 'recurrence_count' => 3, 'recurrence_interval' => 1, 'recurrence_unit' => 'day'])))->toThrow(RuntimeException::class);
    } finally {
        Appointment::flushEventListeners();
    }
    $this->assertDatabaseCount('appointments',0);
    $this->assertDatabaseCount('recurrence_groups',0);
});
