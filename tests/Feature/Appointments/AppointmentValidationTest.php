<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Enums\AppointmentReminderPreset;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\WeddingVendor;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('invalid final appointment state is rejected without writes', function (array $invalid) {
    [$user,$wedding] = appointmentContext();
    expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput($invalid)))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('appointments', 0);
})->with([
    [['title' => '']], [['location' => '']], [['appointment_date' => '2027-02-30']], [['appointment_date' => '2027-1-15']],
    [['start_time' => '24:00']], [['start_time' => '10:60']], [['start_time' => '10:00:60']],
    [['start_time' => null, 'duration' => 60]], [['duration' => 0]], [['duration' => 1441]], [['duration' => -1]], [['duration' => 1.5]],
    [['reminder_preset' => 'arbitrary']], [['reminder_preset' => 'on_day_0900']],
    [['start_time' => null, 'duration' => null, 'reminder_preset' => 'at_start']],
    [['wedding_id' => 1]], [['owner_id' => 1]], [['user_id' => 1]], [['role' => 'owner']], [['status' => 'upcoming']], [['is_cancelled' => false]],
    [['recurrence_group_id' => null]], [['recurrence_sequence' => null]], [['created_at' => null]], [['start_at' => null]],
    [['recurrence_enabled' => false, 'recurrence_count' => 2]],
    [['recurrence_enabled' => true]], [['recurrence_enabled' => true, 'recurrence_count' => 1, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']],
    [['recurrence_enabled' => true, 'recurrence_count' => 31, 'recurrence_interval' => 1, 'recurrence_unit' => 'day']],
    [['recurrence_enabled' => true, 'recurrence_count' => 2, 'recurrence_interval' => 0, 'recurrence_unit' => 'day']],
    [['recurrence_enabled' => true, 'recurrence_count' => 2, 'recurrence_interval' => 31, 'recurrence_unit' => 'day']],
    [['recurrence_enabled' => true, 'recurrence_count' => 2, 'recurrence_interval' => 1, 'recurrence_unit' => 'year']],
]);

test('duration limits optional duration and date only are accepted', function ($time, $duration) {
    [$user,$wedding] = appointmentContext();
    $appointment = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['start_time' => $time, 'duration' => $duration]))->sole();
    expect($appointment->duration)->toBe($duration)->and($appointment->start_time)->toBe($time);
})->with([['10:00:00', 1], ['10:00:00', 1440], ['10:00:00', null], [null, null]]);

test('retained incompatible reminder and recurrence identity edits are rejected', function () {
    [$user,$wedding] = appointmentContext();
    $appointment = app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['reminder_preset' => 'at_start']))->sole();
    foreach ([['start_time' => null], ['recurrence_enabled' => false], ['recurrence_group_id' => null]] as $invalid) {
        expect(fn () => app(UpdateAppointment::class)->handle($user, $appointment, $invalid))->toThrow(ValidationException::class);
    }
    app(UpdateAppointment::class)->handle($user, $appointment, ['start_time' => null, 'reminder_preset' => 'none']);
    expect($appointment->fresh()->duration)->toBeNull();
});

test('foreign vendor and forged loaded relations cannot authorize an association', function () {
    [$user,$wedding] = appointmentContext();
    $foreign = WeddingVendor::factory()->create();
    expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, appointmentInput(['wedding_vendor_id' => $foreign->id])))->toThrow(ValidationException::class);
});

test('every mode accepts exactly its supported reminder presets', function (bool $timed, string $preset, bool $allowed) {
    [$user,$wedding] = appointmentContext();
    $input = appointmentInput(['start_time' => $timed ? '10:00:00' : null, 'duration' => null, 'reminder_preset' => $preset]);
    if ($allowed) {
        $row = app(CreateAppointment::class)->handle($user, $wedding, $input)->sole();
        expect($row->reminder_preset->value)->toBe($preset);
    } else {
        expect(fn () => app(CreateAppointment::class)->handle($user, $wedding, $input))->toThrow(ValidationException::class);
        $this->assertDatabaseCount('appointments', 0);
    }
})->with(function () {
    foreach ([false, true] as $timed) {
        foreach (AppointmentReminderPreset::cases() as $preset) {
            $calendar = in_array($preset->value, ['none', 'on_day_0900', 'day_before_0900', 'two_days_before_0900', 'week_before_0900'], true);
            yield [$timed, $preset->value, $timed ? $preset->value !== 'on_day_0900' : $calendar];
        }
    }
});

test('group corruption is refused during update and cancel without sibling changes', function () {
    [$user,$wedding] = appointmentContext();
    $group = RecurrenceGroup::factory()->create();
    $child = Appointment::factory()->inGroup($group, 1)->create(['wedding_id' => $wedding->id]);
    $before = $child->fresh()->getAttributes();
    expect(fn () => app(UpdateAppointment::class)->handle($user, $child, ['title' => 'Denied']))->toThrow(ValidationException::class);
    expect(fn () => app(CancelAppointment::class)->handle($user, $child))->toThrow(ValidationException::class);
    expect($child->fresh()->getAttributes())->toBe($before);
});
