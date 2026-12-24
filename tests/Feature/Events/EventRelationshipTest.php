<?php

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\RundownItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('preserves UTC instants and exposes persisted relationships without timestamps', function () {
    $event = Event::factory()->create(['start_at' => CarbonImmutable::parse('2027-01-15 03:00:00', 'UTC'), 'end_at' => CarbonImmutable::parse('2027-01-15 04:00:00', 'UTC')]);
    $item = RundownItem::factory()->for($event)->create();

    expect($event->refresh()->status)->toBe(EventStatus::Draft);
    expect($event->start_at)->toBeInstanceOf(CarbonImmutable::class);
    expect(DB::table('events')->find($event->id)->start_at)->toBe('2027-01-15 03:00:00');
    expect($item->event->is($event))->toBeTrue();
    expect($event->wedding->events->modelKeys())->toContain($event->id);
    expect($event->rundownItems->modelKeys())->toBe([$item->id]);
});
