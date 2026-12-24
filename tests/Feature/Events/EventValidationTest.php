<?php

use App\Actions\Events\CreateEvent;
use App\Actions\Events\ScheduleEvent;
use App\Actions\Events\UpdateEvent;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\RundownItem;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
});

test('normalizes local offset and UTC input to the same second precision UTC instant', function (mixed $start, mixed $end) {
    [$user, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'start_at' => $start, 'end_at' => $end]));
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
})->with([
    ['2027-01-15T10:00', '2027-01-15T12:00'],
    ['2027-01-15T10:00+07:00', '2027-01-15T12:00+07:00'],
    ['2027-01-15T10:00:00+07:00', '2027-01-15T12:00:00+07:00'],
    ['2027-01-15T03:00:00Z', '2027-01-15T05:00:00Z'],
    [CarbonImmutable::parse('2027-01-15T03:00:00Z'), CarbonImmutable::parse('2027-01-15T05:00:00Z')],
]);

test('preserves omitted draft fields and permits only paired explicit clearing', function () {
    [$user, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding)]));
    app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => str_repeat('a', 255), 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => '2027-01-15 03:00:00']);
    app(UpdateEvent::class)->handle($user, $wedding, $event, ['start_at' => null, 'end_at' => null, 'expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => null, 'end_at' => null, 'lock_version' => 2]);
    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => str_repeat('a', 256), 'expected_version' => 2, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
});

test('schedules retained unscheduled children but rejects retained out of bounds children', function (bool $outside) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $child = RundownItem::factory()->for($event)->create($outside ? ['start_at' => '2027-01-15 02:00:00', 'end_at' => '2027-01-15 03:00:00'] : []);
    if ($outside) {
        expect(fn () => app(ScheduleEvent::class)->handle($user, $wedding, $event, eventInput(['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])))->toThrow(ValidationException::class);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Draft', 'lock_version' => 0]);
    } else {
        app(ScheduleEvent::class)->handle($user, $wedding, $event, eventInput(['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]));
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 1]);
    }
    $this->assertModelExists($child);
})->with([false, true]);

test('enforces server end boundary and warns when scheduling an already started event', function (int $endOffset, bool $valid) {
    [$user, $wedding] = eventContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    $input = eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule', 'end_at' => CarbonImmutable::now('UTC')->addSeconds($endOffset)->toIso8601String()]);
    if (! $valid) {
        expect(fn () => app(CreateEvent::class)->handle($user, $wedding, $input))->toThrow(ValidationException::class);
    } else {
        try {
            app(CreateEvent::class)->handle($user, $wedding, $input);
            $this->fail('Ongoing warning absent.');
        } catch (EventWarningConfirmationRequired $preview) {
            expect(array_column($preview->warnings, 'code'))->toContain('event_already_started');
        }
        app(CreateEvent::class)->handle($user, $wedding, [...$input, 'acknowledged_warning_fingerprint' => $preview->fingerprint]);
        $this->assertDatabaseHas('events', ['status' => 'Scheduled', 'end_at' => '2027-01-15 05:00:01']);
    }
})->with([[-1, false], [0, false], [1, true]]);

test('creates a multi day Scheduled Event across Jakarta midnight without UTC date confusion', function () {
    [$user, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule', 'start_at' => '2027-01-15T23:00:00', 'end_at' => '2027-01-16T01:00:00']));
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'start_at' => '2027-01-15 16:00:00', 'end_at' => '2027-01-15 18:00:00']);
});
