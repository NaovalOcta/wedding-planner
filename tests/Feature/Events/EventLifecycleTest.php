<?php

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteRundownItem;
use App\Actions\Events\ListEvents;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\SyncEventLifecycle;
use App\Actions\Events\UpdateEvent;
use App\Models\Event;
use App\Models\RundownItem;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
});

test('evaluates due state without GET writes and synchronizes eligible parents idempotently', function (string $status, ?string $readiness, bool $trashed, bool $eligible) {
    [$user, $wedding] = eventContext();
    $wedding->update(['status' => $status, 'onboarding_status' => $readiness]);
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    if ($trashed) {
        $wedding->delete();
    }
    if (! $trashed && $readiness === 'completed') {
        $detail = app(ListEvents::class)->detail($user, $wedding, $event);
        expect($detail['event']['status'])->toBe('Completed');
        expect($detail['event']['persisted_status'])->toBe('Scheduled');
        expect($detail['event']['permissions']['update'])->toBeFalse();
    }
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 0]);
    expect(app(SyncEventLifecycle::class)->handle())->toBe($eligible ? 1 : 0);
    expect(app(SyncEventLifecycle::class)->handle())->toBe(0);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => $eligible ? 'Completed' : 'Scheduled', 'lock_version' => $eligible ? 1 : 0]);
    if (! $eligible) {
        $wedding->restore();
        $wedding->update(['status' => 'Completed', 'onboarding_status' => 'completed']);
        expect(app(SyncEventLifecycle::class)->handle())->toBe(1);
    }
})->with([
    ['Planning', 'completed', false, true], ['In Progress', 'completed', false, true], ['Completed', 'completed', false, true],
    ['Cancelled', 'completed', false, false], ['Planning', null, false, false], ['Planning', 'completed', true, false],
]);

test('cancels then reopens explicitly while preserving child schedules and clearing reason', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 06:00:00', 'end_at' => '2027-01-15 07:00:00']);
    $item = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 06:00:00', 'end_at' => '2027-01-15 07:00:00']);
    app(CancelEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'cancellation_reason' => 'Rain']);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Cancelled', 'cancellation_reason' => 'Rain', 'lock_version' => 1]);
    expect(fn () => app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Denied', 'expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    app(ReopenEvent::class)->handle($user, $wedding, $event, ['expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Draft', 'cancellation_reason' => null, 'lock_version' => 2]);
    $this->assertDatabaseHas('rundown_items', ['id' => $item->id, 'start_at' => '2027-01-15 06:00:00']);
});

test('refuses extending or cancelling effective completed events before the scheduler runs', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'end_at' => '2027-01-16T10:00']))->toThrow(ValidationException::class);
    expect(fn () => app(CancelEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 0]);
});

test('lifecycle command registration is unique and preserves existing Wedding and account schedules', function () {
    $events = collect(app(Schedule::class)->events());
    $event = $events->filter(fn ($entry) => str_contains($entry->command ?? '', 'events:sync-lifecycle'));
    expect($event)->toHaveCount(1);
    expect($event->first()->expression)->toBe('* * * * *');
    expect($event->first()->timezone)->toBe('Asia/Jakarta');
    expect($event->first()->withoutOverlapping)->toBeTrue();
    expect($events->filter(fn ($entry) => str_contains($entry->command ?? '', 'weddings:sync-lifecycle'))->first()->expression)->toBe('1 0 * * *');
    expect($events->filter(fn ($entry) => str_contains($entry->command ?? '', 'accounts:delete-expired'))->first()->expression)->toBe('0 * * * *');
    $this->artisan('events:sync-lifecycle')->assertSuccessful();
});

test('failed lifecycle write leaves raw status and version unchanged', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    Event::saving(fn () => false);
    try {
        expect(fn () => app(SyncEventLifecycle::class)->handle())->toThrow(RuntimeException::class);
    } finally {
        Event::flushEventListeners();
    }
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 0]);
});

test('sync leaves future Draft Cancelled Completed and deleted Events unchanged', function () {
    [$user, $wedding] = eventContext();
    $ids = [];
    foreach (['Draft', 'Cancelled', 'Completed', 'Scheduled'] as $status) {
        $ids[] = Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2027-01-15 03:00:00', 'end_at' => $status === 'Scheduled' ? '2027-01-15 05:00:01' : '2027-01-15 05:00:00'])->id;
    }
    $deleted = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $deleted->delete();
    $before = DB::table('events')->orderBy('id')->get()->toJson();
    expect(app(SyncEventLifecycle::class)->handle())->toBe(0);
    expect(DB::table('events')->orderBy('id')->get()->toJson())->toBe($before);
});

test('restore reconciles only due Scheduled Events at the precise UTC end boundary', function (int $offset, string $expected) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => CarbonImmutable::now('UTC')->addSeconds($offset)]);
    $item = RundownItem::factory()->for($event)->create();
    $event->delete();
    app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => $expected, 'deleted_at' => null, 'lock_version' => 1]);
    $this->assertModelExists($item);
})->with([[-1, 'Completed'], [0, 'Completed'], [1, 'Scheduled']]);

test('completed cancelled and effective completed parents refuse confirmed rundown deletion', function (string $status) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $item = RundownItem::factory()->for($event)->create();
    expect(fn () => app(DeleteRundownItem::class)->handle($user, $wedding, $event, $item, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toThrow(ValidationException::class);
    $this->assertModelExists($item);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
})->with(['Completed', 'Cancelled', 'Scheduled']);
