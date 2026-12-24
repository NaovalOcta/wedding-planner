<?php

use App\Actions\Events\CreateEvent;
use App\Actions\Events\UpdateEvent;
use App\Enums\EventStatus;
use App\Exceptions\EventConflict;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC'));
});

test('saves title only draft and creates a scheduled event with UTC persistence', function () {
    [$owner, $wedding] = eventContext();
    $draft = app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Preparation', 'expected_cycle' => eventCycle($wedding)]);
    $event = app(CreateEvent::class)->handle($owner, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule']));

    expect($draft->status)->toBe(EventStatus::Draft);
    expect($event->status)->toBe(EventStatus::Scheduled);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00', 'lock_version' => 0]);
});

test('rejects invalid final schedules without saving an event', function (array $input, string $field) {
    [$owner, $wedding] = eventContext();
    try {
        app(CreateEvent::class)->handle($owner, $wedding, $input);
        $this->fail('Invalid input was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
    $this->assertDatabaseCount('events', 0);
})->with([
    [['title' => ' ', 'expected_cycle' => '1'], 'title'],
    [['title' => 'Partial', 'start_at' => '2027-01-15T10:00', 'expected_cycle' => '1'], 'end_at'],
    [eventInput(['expected_cycle' => '1', 'end_at' => '2027-01-15T10:00']), 'end_at'],
    [eventInput(['expected_cycle' => '1', 'start_at' => '2027-02-30T10:00']), 'start_at'],
    [eventInput(['expected_cycle' => '1', 'start_at' => '2027-01-15T10:00:00.5']), 'start_at'],
    [eventInput(['expected_cycle' => '1', 'intent' => 'schedule', 'location' => null]), 'location'],
    [eventInput(['expected_cycle' => '1', 'status' => 'Completed']), 'status'],
]);

test('merges patch from persisted fields and refuses partial clearing or stale version', function () {
    [$owner, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($owner, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule']));
    $updated = app(UpdateEvent::class)->handle($owner, $wedding, $event, ['title' => 'Updated', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
    expect($updated->lock_version)->toBe(1);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => '2027-01-15 03:00:00']);
    expect(fn () => app(UpdateEvent::class)->handle($owner, $wedding, $event, ['title' => 'Stale', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(EventConflict::class);
    expect(fn () => app(UpdateEvent::class)->handle($owner, $wedding, $event, ['start_at' => null, 'expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Updated', 'lock_version' => 1]);
});
