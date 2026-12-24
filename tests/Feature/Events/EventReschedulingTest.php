<?php

use App\Actions\Events\RescheduleEvent;
use App\Actions\Events\UpdateEvent;
use App\Models\Event;
use App\Models\RundownItem;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
});

test('requires coordinated shrinking and commits explicit child times atomically once', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $item = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 04:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $untouched = RundownItem::factory()->for($event)->create();
    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['end_at' => '2027-01-15T11:00', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    app(RescheduleEvent::class)->handle($user, $wedding, $event, ['end_at' => '2027-01-15T11:00', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'rundown_items' => [['id' => $item->id, 'start_at' => '2027-01-15T10:30', 'end_at' => '2027-01-15T11:00']]]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'end_at' => '2027-01-15 04:00:00', 'lock_version' => 1]);
    $this->assertDatabaseHas('rundown_items', ['id' => $item->id, 'start_at' => '2027-01-15 03:30:00']);
    $this->assertDatabaseHas('rundown_items', ['id' => $untouched->id, 'start_at' => null]);
});

test('rolls back event all children and version when a later child vetoes persistence', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $first = RundownItem::factory()->for($event)->create();
    $last = RundownItem::factory()->for($event)->create();
    RundownItem::saving(fn (RundownItem $item) => $item->id === $last->id ? false : null);
    try {
        expect(fn () => app(RescheduleEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'end_at' => '2027-01-15T13:00', 'rundown_items' => [['id' => $first->id, 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T11:00'], ['id' => $last->id, 'start_at' => '2027-01-15T11:00', 'end_at' => '2027-01-15T12:00']]]))->toThrow(RuntimeException::class);
    } finally {
        RundownItem::flushEventListeners();
    }
    $this->assertDatabaseHas('events', ['id' => $event->id, 'end_at' => '2027-01-15 05:00:00', 'lock_version' => 0]);
    $this->assertDatabaseHas('rundown_items', ['id' => $first->id, 'start_at' => null]);
    $this->assertDatabaseHas('rundown_items', ['id' => $last->id, 'start_at' => null]);
});

test('coordinated rescheduling rejects duplicate foreign missing and invalid final children without partial writes', function (string $invalid) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $child = RundownItem::factory()->for($event)->create();
    $foreign = RundownItem::factory()->create();
    $times = ['id' => $child->id, 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T11:00'];
    $items = match ($invalid) {
        'duplicate' => [$times, $times],
        'foreign' => [[...$times, 'id' => $foreign->id]],
        'missing' => [[...$times, 'id' => 999999]],
        'partial' => [[...$times, 'end_at' => null]],
        'outside' => [[...$times, 'end_at' => '2027-01-15T14:00']],
        'rename' => [[...$times, 'activity_name' => 'Unauthorized rename']],
    };
    expect(fn () => app(RescheduleEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'end_at' => '2027-01-15T13:00', 'rundown_items' => $items]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'end_at' => '2027-01-15 05:00:00', 'lock_version' => 0]);
    $this->assertDatabaseHas('rundown_items', ['id' => $child->id, 'start_at' => null]);
    $this->assertModelExists($foreign);
})->with(['duplicate', 'foreign', 'missing', 'partial', 'outside', 'rename']);
