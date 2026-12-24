<?php

use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteRundownItem;
use App\Actions\Events\ListEvents;
use App\Actions\Events\UpdateRundownItem;
use App\Models\Event;
use App\Models\RundownItem;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
});

test('creates updates and confirmed hard deletes a rundown with one aggregate revision per operation', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $item = app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Preparation', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
    expect($event->refresh()->lock_version)->toBe(1);
    $this->assertDatabaseHas('rundown_items', ['id' => $item->id, 'start_at' => null, 'end_at' => null]);
    app(UpdateRundownItem::class)->handle($user, $wedding, $event, $item, ['activity_name' => 'Opening', 'expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]);
    expect(fn () => app(DeleteRundownItem::class)->handle($user, $wedding, $event, $item, ['expected_version' => 2, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    app(DeleteRundownItem::class)->handle($user, $wedding, $event, $item, ['expected_version' => 2, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
    $this->assertModelMissing($item);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Draft', 'lock_version' => 3]);
});

test('rejects partial zero and outside scheduled rundown with no writes', function (array $times) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    expect(fn () => app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Opening', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding), ...$times]))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('rundown_items', 0);
    expect($event->refresh()->lock_version)->toBe(0);
})->with([
    [['start_at' => '2027-01-15T10:00']],
    [['start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T10:00']],
    [['start_at' => '2027-01-15T09:59', 'end_at' => '2027-01-15T11:00']],
]);

test('groups unscheduled items and orders scheduled ties by end then id across Jakarta midnight', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $unscheduled = RundownItem::factory()->for($event)->create();
    $later = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 17:00:00', 'end_at' => '2027-01-15 18:00:00']);
    $earlier = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 16:59:00', 'end_at' => '2027-01-15 17:01:00']);
    $tie = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 17:00:00', 'end_at' => '2027-01-15 17:30:00']);
    $detail = app(ListEvents::class)->detail($user, $wedding, $event);
    expect(array_column($detail['rundown']['scheduled'], 'id'))->toBe([$earlier->id, $tie->id, $later->id]);
    expect(array_column($detail['rundown']['unscheduled'], 'id'))->toBe([$unscheduled->id]);
    expect($detail['rundown']['scheduled'][1]['start_at'])->toBe('2027-01-16T00:00:00+07:00');
});
