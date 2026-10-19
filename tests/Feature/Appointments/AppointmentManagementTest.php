<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\SerializeAppointmentData;
use App\Actions\Appointments\UpdateAppointment;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('standalone create partial edit mode switch and repeated cancel preserve authoritative state', function () {
    [$user,$wedding] = appointmentContext();
    $appointment = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput())->sole();
    expect($appointment->start_time)->toBe('10:00:00')->and($appointment->recurrence_group_id)->toBeNull();
    app(UpdateAppointment::class)->handle($user, $appointment, ['title' => 'Changed']);
    expect($appointment->fresh()->duration)->toBe(60)->and($appointment->fresh()->title)->toBe('Changed');
    app(UpdateAppointment::class)->handle($user, $appointment, ['start_time' => null]);
    expect($appointment->fresh()->start_time)->toBeNull()->and($appointment->fresh()->duration)->toBeNull();
    app(CancelAppointment::class)->handle($user, $appointment);
    app(CancelAppointment::class)->handle($user, $appointment);
    app(UpdateAppointment::class)->handle($user, $appointment, ['appointment_date' => '2027-01-17']);
    expect($appointment->fresh()->is_cancelled)->toBeTrue();
});

test('expired reminder saves without delivery and reschedule recalculates expiry despite client flags', function () {
    [$user,$wedding] = appointmentContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    Queue::fake();
    Notification::fake();
    $appointment = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['reminder_preset' => 'at_start', 'reminder_expired' => false]))->sole();
    expect(app(SerializeAppointmentData::class)->handle($appointment, CarbonImmutable::now())['reminder'])->toMatchArray(['expired' => true, 'warning' => 'reminder_expired']);
    $appointment = app(UpdateAppointment::class)->handle($user, $appointment, ['appointment_date' => '2027-01-16', 'reminder_expired' => true]);
    expect(app(SerializeAppointmentData::class)->handle($appointment, CarbonImmutable::now())['reminder'])->toMatchArray(['expired' => false, 'warning' => null]);
    $appointment = app(UpdateAppointment::class)->handle($user, $appointment, ['appointment_date' => '2027-01-14']);
    expect(app(SerializeAppointmentData::class)->handle($appointment, CarbonImmutable::now())['reminder']['expired'])->toBeTrue();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
    $this->assertDatabaseCount('notifications', 0);
});

test('checked persistence failure leaves no appointment', function () {
    [$user,$wedding] = appointmentContext();
    Appointment::creating(fn () => false);
    try {
        expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput()))->toThrow(RuntimeException::class);
    } finally {
        Appointment::flushEventListeners();
    }
    $this->assertDatabaseCount('appointments',0);
});
