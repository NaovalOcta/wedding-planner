<?php

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\RestoreEvent;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\Task;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
});

test('conditionally deletes every lifecycle while preserving recoverable children', function (EventStatus $status, bool $hasChild) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $item = $hasChild ? RundownItem::factory()->for($event)->create() : null;
    $result = app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
    expect($result)->toBe($hasChild ? 'soft_deleted' : 'hard_deleted');
    if ($hasChild) {
        $this->assertSoftDeleted($event);
        $this->assertModelExists($item);
        app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'deleted_at' => null, 'status' => $status === EventStatus::Scheduled ? 'Completed' : $status->value, 'lock_version' => 2]);
    } else {
        $this->assertModelMissing($event);
    }
})->with(EventStatus::cases())->with([false, true]);

test('rejects linked tasks before either soft or hard deletion and preserves foreign survivors', function (bool $hasChild) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    if ($hasChild) {
        RundownItem::factory()->for($event)->create();
    }
    $task = Task::factory()->create(['event_id' => $event->id]);
    expect(fn () => app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'event_id' => $event->id]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'deleted_at' => null, 'lock_version' => 0]);
})->with([false, true]);

test('pivot dependencies refuse both deletion strategies without cascading or leaking foreign identities', function (bool $hasChild, bool $foreign) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    if ($hasChild) {
        RundownItem::factory()->for($event)->create();
    }
    $guestWedding = $foreign ? Wedding::factory()->create() : $wedding;
    $guest = DB::table('guests')->insertGetId(['wedding_id' => $guestWedding->id, 'name' => 'Private foreign fixture', 'created_at' => now('UTC')]);
    DB::table('event_guest')->insert(['event_id' => $event->id, 'guest_id' => $guest]);
    $response = $this->actingAs($user)->deleteJson(route('weddings.events.destroy', [$wedding, $event]), ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
    $response->assertUnprocessable()->assertJsonValidationErrors('dependency');
    expect($response->getContent())->not->toContain('Private foreign fixture');
    $this->assertDatabaseHas('event_guest', ['event_id' => $event->id, 'guest_id' => $guest]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'deleted_at' => null, 'lock_version' => 0]);
})->with([false, true])->with([false, true]);

test('refused Event deletion and restoration roll back version and deleted state', function (string $operation) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    if ($operation !== 'hard') {
        RundownItem::factory()->for($event)->create();
    }
    if ($operation === 'restore') {
        $event->delete();
        Event::restoring(fn () => false);
    } else {
        Event::deleting(fn () => false);
    }
    try {
        expect(fn () => $operation === 'restore' ? app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]) : app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toThrow(RuntimeException::class);
    } finally {
        Event::flushEventListeners();
    }
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
    expect(Event::withTrashed()->findOrFail($event->id)->trashed())->toBe($operation === 'restore');
})->with(['hard', 'soft', 'restore']);

test('unknown inbound Event dependencies refuse deletion before database referential actions run', function () {
    DB::rollBack();
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    try {
        Schema::create('event_dependency_fixture', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
        });
        $dependency = DB::table('event_dependency_fixture')->insertGetId(['event_id' => $event->id]);
        expect(fn () => app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toThrow(ValidationException::class);
        $this->assertDatabaseHas('event_dependency_fixture', ['id' => $dependency, 'event_id' => $event->id]);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
    } finally {
        Schema::dropIfExists('event_dependency_fixture');
        $event->forceDelete();
        WeddingMember::where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});
