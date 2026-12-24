<?php

use App\Actions\Appointments\CalculateAppointmentPeriod;
use App\Actions\Appointments\CalculateAppointmentReminder;
use App\Actions\Appointments\DetermineAppointmentEffectiveStatus;
use App\Actions\Appointments\GenerateAppointmentDates;
use App\Enums\AppointmentEffectiveStatus as Status;
use App\Enums\AppointmentRecurrenceUnit as Unit;
use App\Enums\AppointmentReminderPreset as Preset;
use Carbon\CarbonImmutable;

test('Jakarta periods preserve seconds and cross midnight', function ($time, $duration, $start, $end) {
    $period = (new CalculateAppointmentPeriod)->handle('2027-01-15', $time, $duration);
    expect($period['start']->format('Y-m-d H:i:sP'))->toBe($start)
        ->and($period['end']->format('Y-m-d H:i:sP'))->toBe($end);
})->with([
    [null, null, '2027-01-15 00:00:00+07:00', '2027-01-16 00:00:00+07:00'],
    ['10:15:31', null, '2027-01-15 10:15:31+07:00', '2027-01-16 00:00:00+07:00'],
    ['23:30:00', 60, '2027-01-15 23:30:00+07:00', '2027-01-16 00:30:00+07:00'],
    ['10:00:00', 1440, '2027-01-15 10:00:00+07:00', '2027-01-16 10:00:00+07:00'],
    ['10:00:00', 1, '2027-01-15 10:00:00+07:00', '2027-01-15 10:01:00+07:00'],
]);

test('lifecycle uses inclusive start exclusive end and cancellation priority', function ($time, $duration) {
    $period = (new CalculateAppointmentPeriod)->handle('2027-01-15', $time, $duration);
    $calculator = new DetermineAppointmentEffectiveStatus;
    expect($calculator->handle($period, false, $period['start']->subMicrosecond()))->toBe(Status::Upcoming)
        ->and($calculator->handle($period, false, $period['start']))->toBe(Status::Ongoing)
        ->and($calculator->handle($period, false, $period['end']->subMicrosecond()))->toBe(Status::Ongoing)
        ->and($calculator->handle($period, false, $period['end']))->toBe(Status::Completed)
        ->and($calculator->handle($period, true, $period['start']))->toBe(Status::Cancelled);
})->with([[null, null], ['12:00:00', null], ['23:30:00', 60]]);

test('recurrence uses original anchor including leap years', function () {
    $generator = new GenerateAppointmentDates;
    expect($generator->handle('2027-01-31', 1, Unit::Month, 3))->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and($generator->handle('2028-01-31', 1, Unit::Month, 3))->toBe(['2028-01-31', '2028-02-29', '2028-03-31'])
        ->and($generator->handle('2027-01-31', 2, Unit::Month, 3))->toBe(['2027-01-31', '2027-03-31', '2027-05-31'])
        ->and($generator->handle('2027-01-31', 2, Unit::Week, 3))->toBe(['2027-01-31', '2027-02-14', '2027-02-28'])
        ->and($generator->handle('2027-01-31', 2, Unit::Day, 3))->toBe(['2027-01-31', '2027-02-02', '2027-02-04']);
});

test('reminder presets have exact calendar or elapsed due times', function ($preset, $time, $expected) {
    $result = (new CalculateAppointmentReminder)->handle('2027-01-15', $time, Preset::from($preset), false, CarbonImmutable::parse('2027-01-01T00:00:00Z'));
    expect($result)->toMatchArray(['due_at' => $expected, 'expired' => false, 'eligible' => $expected !== null, 'warning' => null]);
})->with([
    ['none', null, null], ['on_day_0900', null, '2027-01-15T09:00:00+07:00'],
    ['at_start', '16:00:31', '2027-01-15T16:00:31+07:00'],
    ['minutes_5_before', '16:00:31', '2027-01-15T15:55:31+07:00'],
    ['minutes_10_before', '16:00:31', '2027-01-15T15:50:31+07:00'],
    ['minutes_15_before', '16:00:31', '2027-01-15T15:45:31+07:00'],
    ['minutes_30_before', '16:00:31', '2027-01-15T15:30:31+07:00'],
    ['hour_1_before', '16:00:31', '2027-01-15T15:00:31+07:00'],
    ['hours_2_before', '16:00:31', '2027-01-15T14:00:31+07:00'],
    ['day_before_0900', '16:00:31', '2027-01-14T09:00:00+07:00'],
    ['two_days_before_0900', null, '2027-01-13T09:00:00+07:00'],
    ['week_before_0900', null, '2027-01-08T09:00:00+07:00'],
]);

test('expiry compares instants at microsecond precision with equality eligible', function () {
    $calculator = new CalculateAppointmentReminder;
    $due = CarbonImmutable::parse('2027-01-15T02:00:00Z');
    foreach ([$due->subMicrosecond(), $due] as $now) {
        expect($calculator->handle('2027-01-15', null, Preset::OnDay0900, false, $now))->toMatchArray(['expired' => false, 'eligible' => true, 'warning' => null]);
    }
    expect($calculator->handle('2027-01-15', null, Preset::OnDay0900, false, $due->addMicrosecond()))->toMatchArray(['expired' => true, 'eligible' => false, 'warning' => 'reminder_expired']);
    expect($calculator->handle('2027-01-15', null, Preset::OnDay0900, true, $due))->toMatchArray(['expired' => false, 'eligible' => false]);
});
