<?php

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\CreateRundownItem;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteRundownItem;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\RescheduleEvent;
use App\Actions\Events\RestoreEvent;
use App\Actions\Events\ScheduleEvent;
use App\Actions\Events\UpdateEvent;
use App\Actions\Events\UpdateRundownItem;
use App\Actions\Weddings\ResetWedding;
use App\Actions\Weddings\StaleWeddingCycle;
use App\Enums\EventStatus;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/EventContext.php';

const STALE_CYCLE = '999';

function staleCreatePayload(array $overrides = []): array
{
    return ['title' => 'Reception', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'location' => 'Hall', 'expected_cycle' => STALE_CYCLE, ...$overrides];
}

/**
 * @return array{0: User, 1: Wedding, 2: ?Event, 3: ?RundownItem}
 */
function readyWeddingEvent(?string $operation = null): array
{
    [$user, $wedding] = eventContext();
    $event = null;
    $child = null;
    if ($operation !== 'create' && $operation !== null) {
        $event = Event::factory()->for($wedding)->create();
        if ($operation === 'cancel') {
            $event->forceFill(['status' => EventStatus::Scheduled, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00'])->save();
        }
        if ($operation === 'reopen') {
            $event->forceFill(['status' => EventStatus::Cancelled])->save();
        }
        if ($operation === 'restore') {
            $event->delete();
        }
        if (in_array($operation, ['child-update', 'child-delete'], true)) {
            $child = RundownItem::factory()->for($event)->create();
        }
    }

    return [$user, $wedding, $event, $child];
}

test('every mutating Event path rejects a stale planning cycle before any aggregate is touched', function (string $operation) {
    [$user, $wedding, $event, $child] = readyWeddingEvent($operation === 'create' ? null : $operation);
    $stale = ['expected_cycle' => STALE_CYCLE, 'expected_version' => 0];
    $payload = match ($operation) {
        'create' => staleCreatePayload(),
        'update' => [...$stale, 'title' => 'Changed'],
        'schedule' => [...$stale, 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'location' => 'Hall'],
        'reschedule' => [...$stale, 'end_at' => '2027-01-15T12:00', 'rundown_items' => []],
        'cancel' => [...$stale, 'cancellation_reason' => 'Rain'],
        'reopen' => $stale,
        'delete' => [...$stale, 'confirmed' => true],
        'restore' => $stale,
        'child-create' => [...$stale, 'activity_name' => 'Opening'],
        'child-update' => [...$stale, 'activity_name' => 'Opening'],
        'child-delete' => [...$stale, 'confirmed' => true],
    };

    $action = match ($operation) {
        'create' => fn () => app(CreateEvent::class)->handle($user, $wedding, $payload),
        'update' => fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, $payload),
        'schedule' => fn () => app(ScheduleEvent::class)->handle($user, $wedding, $event, $payload),
        'reschedule' => fn () => app(RescheduleEvent::class)->handle($user, $wedding, $event, $payload),
        'cancel' => fn () => app(CancelEvent::class)->handle($user, $wedding, $event, $payload),
        'reopen' => fn () => app(ReopenEvent::class)->handle($user, $wedding, $event, $payload),
        'delete' => fn () => app(DeleteEvent::class)->handle($user, $wedding, $event, $payload),
        'restore' => fn () => app(RestoreEvent::class)->handle($user, $wedding, $event, $payload),
        'child-create' => fn () => app(CreateRundownItem::class)->handle($user, $wedding, $event, $payload),
        'child-update' => fn () => app(UpdateRundownItem::class)->handle($user, $wedding, $event, $child, $payload),
        'child-delete' => fn () => app(DeleteRundownItem::class)->handle($user, $wedding, $event, $child, $payload),
    };

    expect($action)->toThrow(StaleWeddingCycle::class);
    expect(DB::table('events')->where('wedding_id', $wedding->id)->count())->toBe($operation === 'create' ? 0 : 1);
    if ($event !== null) {
        expect($event->fresh()->lock_version)->toBe(0);
    }
    if ($child !== null) {
        expect(DB::table('rundown_items')->where('id', $child->id)->exists())->toBeTrue();
    }
})->with(['create', 'update', 'schedule', 'reschedule', 'cancel', 'reopen', 'delete', 'restore', 'child-create', 'child-update', 'child-delete']);

test('JSON mutation routes return 409 The planning cycle has changed for a stale epoch and never write', function (string $operation) {
    [$user, $wedding, $event, $child] = readyWeddingEvent($operation === 'create' ? null : $operation);
    $stale = ['expected_cycle' => STALE_CYCLE, 'expected_version' => 0];
    $routeAndPayload = match ($operation) {
        'create' => ['post', route('weddings.events.store', $wedding), staleCreatePayload()],
        'update' => ['patch', route('weddings.events.update', [$wedding, $event]), [...$stale, 'title' => 'Changed']],
        'schedule' => ['post', route('weddings.events.schedule', [$wedding, $event]), [...$stale, 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'location' => 'Hall']],
        'reschedule' => ['post', route('weddings.events.reschedule', [$wedding, $event]), [...$stale, 'end_at' => '2027-01-15T12:00', 'rundown_items' => []]],
        'cancel' => ['post', route('weddings.events.cancel', [$wedding, $event]), [...$stale, 'cancellation_reason' => 'Rain']],
        'reopen' => ['post', route('weddings.events.reopen', [$wedding, $event]), $stale],
        'delete' => ['delete', route('weddings.events.destroy', [$wedding, $event]), [...$stale, 'confirmed' => true]],
        'restore' => ['post', route('weddings.events.restore', [$wedding, $event->id]), $stale],
        'child-create' => ['post', route('weddings.events.rundown-items.store', [$wedding, $event]), [...$stale, 'activity_name' => 'Opening']],
        'child-update' => ['patch', route('weddings.events.rundown-items.update', [$wedding, $event, $child->id]), [...$stale, 'activity_name' => 'Opening']],
        'child-delete' => ['delete', route('weddings.events.rundown-items.destroy', [$wedding, $event, $child->id]), [...$stale, 'confirmed' => true]],
    };

    [$method, $route, $payload] = $routeAndPayload;
    $this->actingAs($user)->json($method, $route, $payload)
        ->assertConflict()
        ->assertExactJson(['message' => 'The planning cycle has changed.']);
    expect(DB::table('events')->where('wedding_id', $wedding->id)->count())->toBe($operation === 'create' ? 0 : 1);
    if ($event !== null) {
        expect($event->fresh()->lock_version)->toBe(0);
    }
})->with(['create', 'update', 'schedule', 'reschedule', 'cancel', 'reopen', 'delete', 'restore', 'child-create', 'child-update', 'child-delete']);

test('direct actions reject missing and malformed epochs with a validation failure', function (array $payload) {
    [$user, $wedding, $event] = readyWeddingEvent('update');

    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, [...$payload, 'expected_version' => 0]))->toThrow(ValidationException::class);
    expect($event->fresh()->lock_version)->toBe(0);
})->with([
    'missing' => [[]],
    'empty' => [['expected_cycle' => '']],
    'leading zero' => [['expected_cycle' => '01']],
    'fraction' => [['expected_cycle' => '1.5']],
    'signed' => [['expected_cycle' => '+1']],
    'overflow' => [['expected_cycle' => '18446744073709551616']],
    'non-string' => [['expected_cycle' => 1]],
]);

test('the maximum unsigned BIGINT is a valid format and hits the stale branch, not a validation failure', function () {
    [$user, $wedding, $event] = readyWeddingEvent('update');

    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => '18446744073709551615']))->toThrow(StaleWeddingCycle::class);
    expect($event->fresh()->lock_version)->toBe(0);
});

test('warning acknowledgement does not bypass a stale planning cycle', function () {
    [$user, $wedding] = eventContext();
    Event::factory()->for($wedding)->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 06:00:00']);
    $input = ['title' => 'Overlap', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'expected_cycle' => eventCycle($wedding)];

    try {
        app(CreateEvent::class)->handle($user, $wedding, $input);
        $this->fail('Expected a combined warning.');
    } catch (EventWarningConfirmationRequired $required) {
        $fingerprint = $required->fingerprint;
    }

    expect(fn () => app(CreateEvent::class)->handle($user, $wedding, [...$input, 'expected_cycle' => STALE_CYCLE, 'acknowledged_warning_fingerprint' => $fingerprint]))->toThrow(StaleWeddingCycle::class);
    expect((int) DB::table('events')->count())->toBe(1);
});

test('an old Create request constructed before a Reset and re-onboarding is refused and nothing is persisted', function () {
    [$owner, $wedding] = eventContext();
    app(ResetWedding::class)->handle($owner, $wedding, '1');

    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), [
        'wedding_name' => 'Reset Wedding',
        'bride_name' => 'New Bride',
        'groom_name' => 'New Groom',
        'wedding_date' => '2030-04-05',
        'wedding_end_date' => '2030-04-06',
        'venue' => 'New Venue',
        'address' => 'New Address',
        'city' => 'Jakarta',
        'expected_cycle' => '2',
    ])->assertRedirect();

    $fresh = $wedding->fresh();
    expect($fresh->onboarding_status)->toBe('completed')->and($fresh->planning_cycle_version)->toBe('2');

    expect(fn () => app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Old Request', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'expected_cycle' => '1']))->toThrow(StaleWeddingCycle::class);
    expect((int) DB::table('events')->count())->toBe(0);

    $created = app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Fresh Request', 'start_at' => '2030-04-05T10:00', 'end_at' => '2030-04-05T12:00', 'expected_cycle' => '2']);
    expect($created->title)->toBe('Fresh Request');
});

test('a valid expected_version cannot rescue a stale planning cycle', function () {
    [$user, $wedding, $event] = readyWeddingEvent('update');

    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Stale Cycle', 'expected_version' => $event->lock_version, 'expected_cycle' => STALE_CYCLE]))->toThrow(StaleWeddingCycle::class);
    expect($event->fresh()->title)->not->toBe('Stale Cycle')->and($event->fresh()->lock_version)->toBe(0);
});

test('an inactive actor cannot mutate an Event and the aggregate is untouched', function () {
    [$user, $wedding, $event] = readyWeddingEvent('update');
    $user->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now('UTC')->subDays(31)])->save();

    expect(fn () => app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Ghost', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]))->toThrow(AuthorizationException::class);
    expect($event->fresh()->title)->not->toBe('Ghost')->and($event->fresh()->lock_version)->toBe(0);

    expect(fn () => app(CreateEvent::class)->handle($user, $wedding, ['title' => 'Ghost Create', 'expected_cycle' => eventCycle($wedding)]))->toThrow(AuthorizationException::class);
    expect(DB::table('events')->where('title', 'Ghost Create')->exists())->toBeFalse();
});

test('Inertia write visits receive a scoped 303 with an expected_cycle error instead of a raw conflict page', function () {
    [$user, $wedding, $event] = readyWeddingEvent('update');

    $this->actingAs($user)->withHeader('X-Inertia', 'true')
        ->patch(route('weddings.events.update', [$wedding, $event]), ['title' => 'Stale', 'expected_version' => 0, 'expected_cycle' => STALE_CYCLE])
        ->assertStatus(303)
        ->assertRedirect(route('weddings.events.index', $wedding))
        ->assertSessionHasErrors('expected_cycle');
    expect($event->fresh()->title)->not->toBe('Stale');
});

test('writer first against a Reset erases the new Event and bumps the cycle while the root survives', function () {
    [$owner, $wedding] = eventContext();
    app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Before Reset', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'expected_cycle' => '1']);
    expect(DB::table('events')->count())->toBe(1);

    app(ResetWedding::class)->handle($owner, $wedding, '1');

    expect((int) DB::table('events')->count())->toBe(0);
    expect((int) DB::table('weddings')->where('id', $wedding->id)->count())->toBe(1);
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
});

test('Reset first refuses the stale Create and removes any chance of a stale write on a gone Event', function () {
    [$owner, $wedding] = eventContext();
    $event = app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Before Reset', 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T12:00', 'expected_cycle' => '1']);
    app(ResetWedding::class)->handle($owner, $wedding, '1');
    $this->actingAs($owner)->post(route('weddings.onboarding.complete', $wedding), [
        'wedding_name' => 'Reset Wedding',
        'bride_name' => 'New Bride',
        'groom_name' => 'New Groom',
        'wedding_date' => '2030-04-05',
        'wedding_end_date' => '2030-04-06',
        'venue' => 'New Venue',
        'address' => 'New Address',
        'city' => 'Jakarta',
        'expected_cycle' => '2',
    ])->assertRedirect();

    expect(fn () => app(CreateEvent::class)->handle($owner, $wedding, ['title' => 'Stale Draft', 'expected_cycle' => '1']))->toThrow(StaleWeddingCycle::class);
    expect((int) DB::table('events')->count())->toBe(0);
    expect(fn () => app(UpdateEvent::class)->handle($owner, $wedding, $event, ['title' => 'Ghost', 'expected_version' => 0, 'expected_cycle' => '1']))->toThrow(StaleWeddingCycle::class);
    expect(fn () => app(UpdateEvent::class)->handle($owner, $wedding, $event, ['title' => 'Ghost', 'expected_version' => 0, 'expected_cycle' => '2']))->toThrow(ModelNotFoundException::class);
});

test('the three Event read surfaces expose the same shared planning cycle epoch', function () {
    useInertiaTestingView();
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();

    $this->actingAs($user)->get(route('weddings.events.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.planningCycleVersion', '1')->where('weddingId', $wedding->id));

    $this->actingAs($user)->get(route('weddings.events.show', [$wedding, $event]))
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.planningCycleVersion', '1')->where('weddingId', $wedding->id));

    $event->delete();
    $this->actingAs($user)->get(route('weddings.events.deleted.show', [$wedding, $event->id]))
        ->assertInertia(fn (Assert $page) => $page->where('navigationContext.planningCycleVersion', '1')->where('weddingId', $wedding->id));
});
