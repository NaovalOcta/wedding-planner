<?php

use App\Actions\Appointments\CalculateAppointmentPeriod;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\EnsureAppointmentScheduleAvailable;
use App\Actions\Appointments\UpdateAppointment;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('all intersecting periods including history and either cross midnight direction are rejected', function (array $existing, array $candidate) {
    [$user,$wedding] = appointmentContext();
    app(CreateAppointment::class)->handle($user, $wedding, appointmentInput($existing));
    expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput($candidate)))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('appointments', 1);
})->with([
    [['start_time' => null, 'duration' => null], []],
    [['start_time' => null, 'duration' => null], ['start_time' => null, 'duration' => null]],
    [[], ['start_time' => '10:59:59']],
    [['duration' => null], ['start_time' => '23:59:59', 'duration' => 1]],
    [['appointment_date' => '2020-01-01'], ['appointment_date' => '2020-01-01']],
    [['start_time' => '23:30', 'duration' => 60], ['appointment_date' => '2027-01-16', 'start_time' => null, 'duration' => null]],
    [['appointment_date' => '2027-01-16', 'start_time' => null, 'duration' => null], ['start_time' => '23:30', 'duration' => 60]],
]);

test('adjacent slots different Weddings self update and cancellation are allowed', function () {
    [$user,$wedding] = appointmentContext();
    $first = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput())->sole();
    app(UpdateAppointment::class)->handle($user, $first, ['title' => 'Self']);
    app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['start_time' => '11:00']));
    [$otherUser,$otherWedding] = appointmentContext();
    app(CreateAppointment::class)->handle($otherUser, $otherWedding, appointmentInput());
    app(CancelAppointment::class)->handle($user, $first);
    app(CreateAppointment::class)->handle($user, $wedding, appointmentInput());
    app(UpdateAppointment::class)->handle($user, $first, ['start_time' => '11:00']);
    $this->assertDatabaseCount('appointments', 4);
});

test('rejected reschedule preserves every old field and batch overlap is refused', function () {
    [$user,$wedding] = appointmentContext();
    $first = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput())->sole();
    $second = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['start_time' => '11:00']))->sole();
    $before = $second->getAttributes();
    expect(fn () => app(UpdateAppointment::class)->handle($user, $second, ['start_time' => '10:30', 'title' => 'Invalid']))->toThrow(ValidationException::class);
    expect($second->fresh()->getAttributes())->toBe($before);
    $period = app(CalculateAppointmentPeriod::class)->handle('2027-02-01', '10:00:00', 60);
    expect(fn () => app(EnsureAppointmentScheduleAvailable::class)->handle($wedding,[$period, $period]))->toThrow(ValidationException::class);
});
