<?php

use App\Actions\Appointments\SummarizeAppointments;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('summary counts occurrences independently from grouped pages and bounds nearest to five', function () {
    [$user, $wedding] = appointmentContext();
    $now = CarbonImmutable::parse('2027-01-15T00:00:00+07:00');
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 6]);
    for ($sequence = 1; $sequence <= 6; $sequence++) {
        Appointment::factory()->inGroup($group, $sequence)->create(['appointment_date' => '2027-02-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT)]);
    }
    Appointment::factory()->for($wedding)->dateOnly()->create(['appointment_date' => '2027-01-15']);
    Appointment::factory()->for($wedding)->cancelled()->create();
    Appointment::factory()->for($wedding)->create(['appointment_date' => '2020-01-01']);
    Appointment::factory()->create(['appointment_date' => '2027-01-16']);

    $result = app(SummarizeAppointments::class)->handle($user, $wedding, $now);

    expect($result['statistics'])->toBe(['total' => 9, 'upcoming' => 6, 'ongoing' => 1, 'completed' => 1, 'cancelled' => 1]);
    expect(array_column($result['nearestAppointments'], 'appointment_date'))->toBe(['2027-02-01', '2027-02-02', '2027-02-03', '2027-02-04', '2027-02-05']);
    expect($result['assessedAt'])->toBe('2027-01-15T00:00:00+07:00');
});

test('nearest excludes exact-start ongoing records and empty summaries return truthful zeros', function () {
    [$user, $wedding] = appointmentContext();
    $now = CarbonImmutable::parse('2027-01-15T10:00:00+07:00');
    $summary = app(SummarizeAppointments::class);
    expect($summary->handle($user, $wedding, $now)['statistics'])->toBe(['total' => 0, 'upcoming' => 0, 'ongoing' => 0, 'completed' => 0, 'cancelled' => 0]);
    Appointment::factory()->for($wedding)->create();

    $result = $summary->handle($user, $wedding, $now);

    expect($result['statistics']['ongoing'])->toBe(1);
    expect($result['nearestAppointments'])->toBe([]);
});
