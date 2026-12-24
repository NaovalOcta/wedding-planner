<?php

use App\Actions\Appointments\BuildAppointmentReadQuery;
use App\Actions\Appointments\CalculateAppointmentPeriod;
use App\Actions\Appointments\DetermineAppointmentEffectiveStatus;
use App\Actions\Events\DetermineEventLifecycleStatus;
use App\Actions\Weddings\ListWeddingDashboardActivities;
use App\Enums\EventStatus;
use App\Models\Appointment;
use App\Models\Event;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

test('dashboard activities combine ongoing and upcoming sources before the four item limit', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $day = Appointment::factory()->dateOnly()->for($wedding)->create(['appointment_date' => '2026-12-09', 'title' => 'All day']);
    $event = Event::factory()->scheduled()->for($wedding)->create(['title' => 'Ongoing event', 'start_at' => '2026-12-09 02:00:00', 'end_at' => '2026-12-09 04:00:00']);
    $appointment = Appointment::factory()->for($wedding)->create(['title' => 'Upcoming appointment', 'appointment_date' => '2026-12-09', 'start_time' => '10:05:00', 'duration' => 30]);
    $upcoming = Event::factory()->scheduled()->for($wedding)->create(['title' => 'Upcoming event', 'start_at' => '2026-12-09 03:05:00', 'end_at' => '2026-12-09 04:05:00']);
    Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 02:00:00', 'end_at' => '2026-12-09 03:00:00']);
    Appointment::factory()->cancelled()->for($wedding)->create(['appointment_date' => '2026-12-09']);
    Event::factory()->scheduled()->create(['title' => 'Foreign event', 'start_at' => '2026-12-09 02:00:00', 'end_at' => '2026-12-09 04:00:00']);

    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, true, true);
    expect(array_column($items, 'key'))->toBe([(string) $day->id, (string) $event->id, (string) $upcoming->id, (string) $appointment->id])
        ->and(array_column($items, 'kind'))->toBe(['appointment', 'event', 'event', 'appointment'])
        ->and($items[0]['timeLabel'])->toBeNull();
});

test('appointment SQL and domain period agree on boundary cases', function (string $date, ?string $time, ?int $duration, bool $cancelled, string $expected) {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $appointment = Appointment::factory()->for($wedding)->create(['appointment_date' => $date, 'start_time' => $time, 'duration' => $duration, 'is_cancelled' => $cancelled]);
    $period = app(CalculateAppointmentPeriod::class)->handle($date, $time, $duration);
    $domain = app(DetermineAppointmentEffectiveStatus::class)->handle($period, $cancelled, $now)->value;
    $sql = app(BuildAppointmentReadQuery::class)->handle($wedding, $now)->where('id', $appointment->id)->first();
    expect($domain)->toBe($expected)->and($sql->effective_status)->toBe($expected);
})->with([
    ['2026-12-09', null, null, false, 'ongoing'],
    ['2026-12-09', '09:30:00', null, false, 'ongoing'],
    ['2026-12-09', '09:00:00', 60, false, 'completed'],
    ['2026-12-09', '10:00:00', 60, false, 'ongoing'],
    ['2026-12-09', '10:05:00', 60, false, 'upcoming'],
    ['2026-12-08', '23:30:00', 720, false, 'ongoing'],
    ['2026-12-10', '09:00:00', 60, true, 'cancelled'],
]);

test('recurrence representatives are chosen only from eligible occurrences', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 3]);
    Appointment::factory()->inGroup($group, 1)->create(['appointment_date' => '2026-12-09', 'start_time' => '09:00:00', 'duration' => 60]);
    $eligible = Appointment::factory()->inGroup($group, 2)->create(['appointment_date' => '2026-12-09', 'start_time' => '10:15:00', 'duration' => 30]);
    Appointment::factory()->inGroup($group, 3)->create(['appointment_date' => '2026-12-09', 'start_time' => '11:00:00', 'duration' => 30]);

    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, false, true);
    expect($items)->toHaveCount(1)->and($items[0]['key'])->toBe((string) $eligible->id)->and($items[0]['timing'])->toBe('upcoming');
});

test('invalid earlier appointment occurrence cannot consume its recurrence representative', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 2]);
    Appointment::factory()->inGroup($group, 1)->create(['appointment_date' => '2026-12-09', 'start_time' => '10:05:00', 'duration' => 0]);
    $valid = Appointment::factory()->inGroup($group, 2)->create(['appointment_date' => '2026-12-09', 'start_time' => '10:15:00', 'duration' => 30]);
    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, false, true);
    expect($items)->toHaveCount(1)->and($items[0]['key'])->toBe((string) $valid->id);
});

test('ongoing recurrence is preferred over a later future occurrence', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 2]);
    $ongoing = Appointment::factory()->inGroup($group, 1)->create(['appointment_date' => '2026-12-09', 'start_time' => '09:30:00', 'duration' => 60]);
    Appointment::factory()->inGroup($group, 2)->create(['appointment_date' => '2026-12-09', 'start_time' => '10:15:00', 'duration' => 30]);
    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, false, true);
    expect($items)->toHaveCount(1)->and($items[0]['key'])->toBe((string) $ongoing->id)->and($items[0]['timing'])->toBe('ongoing');
});

test('recurrence containing a foreign wedding occurrence is excluded', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $other = Wedding::factory()->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create(['recurrence_count' => 2]);
    Appointment::factory()->inGroup($group, 1)->create(['appointment_date' => '2026-12-09', 'start_time' => '10:15:00']);
    Appointment::factory()->inGroup($group, 2)->create(['wedding_id' => $other->id, 'appointment_date' => '2026-12-09', 'start_time' => '10:30:00']);
    expect(app(ListWeddingDashboardActivities::class)->handle($wedding, $now, false, true))->toBeEmpty();
});

test('event visibility agrees with lifecycle at the exact UTC end boundary', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    $finished = Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 02:00:00', 'end_at' => '2026-12-09 03:00:00']);
    $active = Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 03:00:00', 'end_at' => '2026-12-09 04:00:00']);
    $lifecycle = app(DetermineEventLifecycleStatus::class);
    expect($lifecycle->handle($finished->fresh(), $now->utc())->value)->toBe('Completed')
        ->and($lifecycle->handle($active->fresh(), $now->utc())->value)->toBe('Scheduled');
    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, true, false);
    expect($items)->toHaveCount(1)->and($items[0]['key'])->toBe((string) $active->id)->and($items[0]['timing'])->toBe('ongoing');
});

test('draft completed cancelled and soft deleted events cannot occupy an activity slot', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    foreach ([EventStatus::Draft, EventStatus::Completed, EventStatus::Cancelled] as $status) {
        Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2026-12-09 03:05:00', 'end_at' => '2026-12-09 04:00:00']);
    }
    $deleted = Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 03:05:00', 'end_at' => '2026-12-09 04:00:00']);
    $deleted->delete();
    Event::factory()->scheduled()->for($wedding)->create(['start_at' => null, 'end_at' => '2026-12-09 04:00:00']);
    Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 04:00:00', 'end_at' => '2026-12-09 03:30:00']);
    $eligible = Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 03:10:00', 'end_at' => '2026-12-09 04:00:00']);

    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, true, false);
    expect($items)->toHaveCount(1)->and($items[0]['key'])->toBe((string) $eligible->id);
});

test('event identifier tie breaks use numeric order', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    foreach ([10, 9] as $id) {
        Event::factory()->scheduled()->for($wedding)->create(['id' => $id, 'start_at' => '2026-12-09 04:00:00', 'end_at' => '2026-12-09 05:00:00']);
    }
    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, true, false);
    expect(array_column($items, 'key'))->toBe(['9', '10']);
});

test('activity ordering keeps exact identifiers beyond JavaScript integer precision', function () {
    $action = app(ListWeddingDashboardActivities::class);
    $compare = new ReflectionMethod($action, 'compare');
    $base = ['timing' => 'upcoming', '_start' => 1, 'kind' => 'event'];
    expect($compare->invoke($action, [...$base, 'key' => '9007199254740993'], [...$base, 'key' => '9007199254740994']))->toBeLessThan(0)
        ->and($compare->invoke($action, [...$base, 'key' => '9'], [...$base, 'key' => '10']))->toBeLessThan(0)
        ->and($compare->invoke($action, [...$base, 'kind' => 'event', 'key' => '10'], [...$base, 'kind' => 'appointment', 'key' => '1']))->toBeLessThan(0);
});

test('activity source permissions exclude denied source and start only appointment preserves its time', function () {
    $now = CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Jakarta');
    $wedding = Wedding::factory()->create();
    Appointment::factory()->timedWithoutDuration()->for($wedding)->create(['appointment_date' => '2026-12-09', 'start_time' => '09:30:00']);
    Event::factory()->scheduled()->for($wedding)->create(['start_at' => '2026-12-09 02:00:00', 'end_at' => '2026-12-09 04:00:00']);
    $eventQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$eventQueries): void {
        if (str_contains(strtolower($query->sql), 'from `events`')) {
            $eventQueries[] = $query->sql;
        }
    });
    $items = app(ListWeddingDashboardActivities::class)->handle($wedding, $now, false, true);
    expect($items)->toHaveCount(1)->and($items[0]['kind'])->toBe('appointment')->and($items[0]['timeLabel'])->toBe('09:30 WIB')
        ->and($eventQueries)->toBeEmpty();
});
