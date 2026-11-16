<?php

use App\Actions\Events\ListEvents;
use App\Actions\Weddings\UpdateWedding;
use App\Models\Event;
use App\Models\RundownItem;

require_once __DIR__.'/../../Fixtures/EventContext.php';

test('Wedding date edits retain Event and Rundown UTC schedules and expose current range warning', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $child = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 04:00:00']);
    $input = $wedding->only(['wedding_name', 'bride_name', 'groom_name', 'description', 'venue', 'address', 'city']);
    app(UpdateWedding::class)->handle($user, $wedding, [...$input, 'wedding_date' => '2027-01-20', 'wedding_end_date' => '2027-01-20', 'expected_cycle' => eventCycle($wedding)]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'start_at' => '2027-01-15 03:00:00', 'lock_version' => 0]);
    $this->assertDatabaseHas('rundown_items', ['id' => $child->id, 'start_at' => '2027-01-15 03:00:00']);
    expect(array_column(app(ListEvents::class)->detail($user, $wedding, $event)['warnings'], 'code'))->toContain('outside_wedding_range');
});
