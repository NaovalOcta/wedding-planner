<?php

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\EvaluateEventWarnings;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\ScheduleEvent;
use App\Actions\Events\UpdateEvent;
use App\Actions\Events\UpdateRundownItem;
use App\Enums\EventStatus;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
});

test('ongoing warning includes exact start equality but excludes a future start', function (int $offset, bool $ongoing) {
    [$user, $wedding] = eventContext();
    $now = CarbonImmutable::parse('2027-01-15T03:00:00Z');
    $event = new Event;
    $event->forceFill(['status' => EventStatus::Scheduled, 'start_at' => $now->addSeconds($offset), 'end_at' => $now->addHour()]);
    $warnings = app(EvaluateEventWarnings::class)->handle($wedding, $event, new Collection, $now);
    expect(in_array('event_already_started', array_column($warnings, 'code'), true))->toBe($ongoing);
})->with([[-1, true], [0, true], [1, false]]);

test('accepts a one second Event and Rundown interval at identical parent bounds', function () {
    [$user, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule', 'start_at' => '2027-01-15T10:00:00', 'end_at' => '2027-01-15T10:00:01']));
    $child = app(CreateRundownItem::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'activity_name' => 'Moment', 'start_at' => '2027-01-15T10:00:00', 'end_at' => '2027-01-15T10:00:01']);
    $this->assertDatabaseHas('rundown_items', ['id' => $child->id, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 03:00:01']);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 1]);
});

test('end only Draft input reports the missing start without writing', function () {
    [$user, $wedding] = eventContext();
    try {
        app(CreateEvent::class)->handle($user, $wedding, ['title' => 'Partial', 'end_at' => '2027-01-15T12:00', 'expected_cycle' => eventCycle($wedding)]);
        $this->fail('Partial interval accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('start_at');
    }
    $this->assertDatabaseCount('events', 0);
});

test('scheduling validates and retains both scheduled and unscheduled existing activities', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $scheduled = RundownItem::factory()->for($event)->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $unscheduled = RundownItem::factory()->for($event)->create();
    app(ScheduleEvent::class)->handle($user, $wedding, $event, eventInput(['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]));
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'Scheduled', 'lock_version' => 1]);
    $this->assertDatabaseHas('rundown_items', ['id' => $scheduled->id, 'end_at' => '2027-01-15 05:00:00']);
    $this->assertDatabaseHas('rundown_items', ['id' => $unscheduled->id, 'start_at' => null]);
});

test('Draft child boundary warning allows confirmed continuation and absent parent times invent no boundary', function () {
    [$user, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($user, $wedding, eventInput(['expected_cycle' => eventCycle($wedding)]));
    $input = ['activity_name' => 'Early preparation', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-15T09:00', 'end_at' => '2027-01-15T10:00'];
    try {
        app(CreateRundownItem::class)->handle($user, $wedding, $event, $input);
        $this->fail('Expected boundary warning.');
    } catch (EventWarningConfirmationRequired $preview) {
        expect(array_column($preview->warnings, 'code'))->toContain('rundown_outside_draft_event');
    }
    $this->assertDatabaseCount('rundown_items', 0);
    app(CreateRundownItem::class)->handle($user, $wedding, $event, [...$input, 'acknowledged_warning_fingerprint' => $preview->fingerprint]);
    $withoutTimes = Event::factory()->for($wedding)->create();
    app(CreateRundownItem::class)->handle($user, $wedding, $withoutTimes, $input);
    $this->assertDatabaseCount('rundown_items', 2);
});

test('invalid source lifecycles refuse cancellation or reopen without changing version', function (string $operation, string $status) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    expect(fn () => $operation === 'cancel' ? app(CancelEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]) : app(ReopenEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => $status, 'lock_version' => 0]);
})->with([['cancel', 'Draft'], ['cancel', 'Completed'], ['cancel', 'Cancelled'], ['reopen', 'Draft'], ['reopen', 'Scheduled'], ['reopen', 'Completed']]);

test('restore refuses active hard deleted and foreign Event identities', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $foreign = Event::factory()->create();
    $foreign->delete();
    expect(fn () => app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(RestoreEvent::class)->handle($user, $wedding, $foreign, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ModelNotFoundException::class);
    app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]);
    expect(fn () => app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ModelNotFoundException::class);
    $this->assertSoftDeleted($foreign);
});

test('direct and HTTP mutations scope both Event and Rundown to persisted parents', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $foreign = Event::factory()->create();
    $child = RundownItem::factory()->for($foreign)->create();
    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $foreign, ['title' => 'Denied', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(UpdateRundownItem::class)->handle($user, $wedding, $event, $child, ['activity_name' => 'Denied', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(NotFoundHttpException::class);
    $this->actingAs($user)->patchJson(route('weddings.events.update', [$wedding, $foreign]), ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'title' => 'Denied'])->assertNotFound();
    $this->patchJson(route('weddings.events.rundown-items.update', [$wedding, $event, $child]), ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'activity_name' => 'Denied'])->assertNotFound();
    $this->assertDatabaseHas('events', ['id' => $foreign->id, 'lock_version' => 0]);
});

test('same Wedding task references reject hard and soft Event deletion while the model relation remains scoped', function (bool $hasChild) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    if ($hasChild) {
        RundownItem::factory()->for($event)->create();
    }
    $task = Task::factory()->for($wedding)->create(['event_id' => $event->id]);
    expect($event->tasks->modelKeys())->toBe([$task->id]);
    expect(fn () => app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'event_id' => $event->id]);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'deleted_at' => null, 'lock_version' => 0]);
})->with([false, true]);

test('migration rollback refuses recoverable or revision data even when all children have full schedules', function (string $condition) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    if ($condition === 'recoverable') {
        $event->delete();
    } else {
        $event->lock_version = 1;
        $event->save();
    }
    $migration = require database_path('migrations/2026_10_24_065635_align_event_and_rundown_management_schema.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Rollback would discard');
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => $condition === 'recoverable' ? 0 : 1]);
})->with(['recoverable', 'revision']);

test('trashed Event children reject direct and HTTP mutations without changing retained data', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $child = RundownItem::factory()->for($event)->create();
    $event->delete();
    expect(fn () => app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Denied', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(ModelNotFoundException::class);
    $this->actingAs($user)->postJson(route('weddings.events.rundown-items.store', [$wedding, $event]), ['activity_name' => 'Denied', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertNotFound();
    $this->patchJson(route('weddings.events.rundown-items.update', [$wedding, $event, $child]), ['activity_name' => 'Denied', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertNotFound();
    $this->deleteJson(route('weddings.events.rundown-items.destroy', [$wedding, $event, $child]), ['confirmed' => true, 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertNotFound();
    $this->assertModelExists($child);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
});

test('warning acknowledgment never bypasses hard validation or current parent authority', function () {
    [$user, $wedding] = eventContext();
    $input = eventInput(['expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-17T10:00', 'end_at' => '2027-01-17T12:00']);
    try {
        app(CreateEvent::class)->handle($user, $wedding, $input);
        $this->fail('Expected range warning.');
    } catch (EventWarningConfirmationRequired $preview) {
        $fingerprint = $preview->fingerprint;
    }
    expect(fn () => app(CreateEvent::class)->handle($user, $wedding, [...$input, 'end_at' => $input['start_at'], 'acknowledged_warning_fingerprint' => $fingerprint]))->toThrow(ValidationException::class);
    $wedding->update(['status' => 'Cancelled']);
    expect(fn () => app(CreateEvent::class)->handle($user, $wedding, [...$input, 'acknowledged_warning_fingerprint' => $fingerprint]))->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('events', 0);
});
