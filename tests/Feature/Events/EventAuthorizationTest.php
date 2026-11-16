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
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Policies\EventPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

require_once __DIR__.'/../../Fixtures/EventContext.php';

test('applies persisted parent readiness before event authority', function (string $status, ?string $readiness, bool $ownerRead, bool $ownerWrite, bool $memberRead) {
    [$owner, $wedding] = eventContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $event = Event::factory()->for($wedding)->create();
    $wedding->update(['status' => $status, 'onboarding_status' => $readiness]);
    $policy = app(EventPolicy::class);

    expect($policy->view($owner, $event))->toBe($ownerRead);
    expect($policy->update($owner, $event))->toBe($ownerWrite);
    expect($policy->view($member, $event))->toBe($memberRead);
    expect($policy->update($member, $event))->toBeFalse();
})->with([
    ['Planning', 'completed', true, true, true],
    ['In Progress', 'completed', true, true, true],
    ['Completed', 'completed', true, true, true],
    ['Cancelled', 'completed', true, false, false],
    ['Planning', null, false, false, false],
    ['Unknown', 'completed', false, false, false],
]);

test('ignores forged cached parent and rejects trashed persisted wedding', function () {
    [$owner, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $event->setRelation('wedding', Wedding::factory()->make());
    $wedding->delete();

    expect(app(EventPolicy::class)->view($owner, $event))->toBeFalse();
    expect(app(EventPolicy::class)->delete($owner, $event))->toBeFalse();
});

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
});

test('every direct mutation rechecks current membership and parent restrictions before any aggregate write', function (string $operation, string $parent) {
    [$user, $wedding] = eventContext();
    $status = match ($operation) {
        'cancel' => 'Scheduled', 'reopen' => 'Cancelled', default => 'Draft'
    };
    $event = Event::factory()->for($wedding)->create(['status' => $status, 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00', 'location' => 'Hall']);
    $child = RundownItem::factory()->for($event)->create();
    if ($operation === 'restore') {
        $event->delete();
    }
    if ($parent === 'member' || $parent === 'unknown') {
        WeddingMember::where('user_id', $user->id)->update(['role' => $parent]);
    }
    if ($parent === 'cancelled') {
        $wedding->update(['status' => 'Cancelled']);
    }
    if ($parent === 'incomplete') {
        $wedding->update(['onboarding_status' => null]);
    }
    if ($parent === 'trashed') {
        $wedding->delete();
    }
    $wedding->status = 'Planning';
    $wedding->onboarding_status = 'completed';
    $call = fn () => match ($operation) {
        'create' => app(CreateEvent::class)->handle($user, $wedding, ['title' => 'Forged write', 'expected_cycle' => eventCycle($wedding)]),
        'update' => app(UpdateEvent::class)->handle($user, $wedding, $event, ['title' => 'Forged write', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'schedule' => app(ScheduleEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'reschedule' => app(RescheduleEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'cancel' => app(CancelEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'reopen' => app(ReopenEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'delete' => app(DeleteEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]),
        'restore' => app(RestoreEvent::class)->handle($user, $wedding, $event, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'child-create' => app(CreateRundownItem::class)->handle($user, $wedding, $event, ['activity_name' => 'Forged write', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'child-update' => app(UpdateRundownItem::class)->handle($user, $wedding, $event, $child, ['activity_name' => 'Forged write', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)]),
        'child-delete' => app(DeleteRundownItem::class)->handle($user, $wedding, $event, $child, ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true]),
    };
    expect($call)->toThrow($parent === 'trashed' ? ModelNotFoundException::class : AuthorizationException::class);
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
    $this->assertDatabaseCount('events', 1);
    $this->assertModelExists($child);
})->with(['create', 'update', 'schedule', 'reschedule', 'cancel', 'reopen', 'delete', 'restore', 'child-create', 'child-update', 'child-delete'])->with(['member', 'unknown', 'cancelled', 'incomplete', 'trashed']);
