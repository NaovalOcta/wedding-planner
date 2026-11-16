<?php

use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/EventContext.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01T00:00:00Z'));
    useInertiaTestingView();
});

test('HTTP creation and patch expose UTC Jakarta data and native stale conflict feedback', function () {
    [$user, $wedding] = eventContext();
    $this->actingAs($user)->post(route('weddings.events.store', $wedding), eventInput(['expected_cycle' => eventCycle($wedding), 'intent' => 'schedule']))->assertRedirect();
    $event = Event::sole();
    $this->get(route('weddings.events.show', [$wedding, $event]))->assertInertia(fn (Assert $page) => $page->component('events/show', false)->where('timezone', 'Asia/Jakarta')->where('event.start_at', '2027-01-15T10:00:00+07:00')->where('event.version', 0)->where('event.permissions.update', true)->missing('event.wedding_id'));
    $this->patch(route('weddings.events.update', [$wedding, $event]), ['title' => 'Changed', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $this->patchJson(route('weddings.events.update', [$wedding, $event]), ['title' => 'Stale', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertConflict()->assertJsonPath('code', 'event_changed');
    $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Changed', 'lock_version' => 1]);
});

test('HTTP warning uses flash instead of validation errors and writes only after acknowledgment', function () {
    [$user, $wedding] = eventContext();
    $input = eventInput(['expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-17T10:00', 'end_at' => '2027-01-17T12:00']);
    $url = route('weddings.events.store', $wedding);
    $response = $this->actingAs($user)->from(route('weddings.events.index', $wedding))->post($url, $input);
    $response->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('event_confirmation.required', true);
    $this->assertDatabaseCount('events', 0);
    $fingerprint = session('inertia.flash_data.event_confirmation.fingerprint');
    expect($fingerprint)->toBeString();
    $this->post($url, [...$input, 'acknowledged_warning_fingerprint' => $fingerprint])->assertRedirect()->assertInertiaFlash('event_feedback.result', 'saved');
    $this->assertDatabaseCount('events', 1);
});

test('HTTP enforces membership scoping readiness and guest middleware', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    $this->get(route('weddings.events.index', $wedding))->assertRedirect(route('login.owner'));
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $this->actingAs($member)->get(route('weddings.events.index', $wedding))->assertInertia(fn (Assert $page) => $page->component('events/index', false)->where('permissions.create', false));
    $this->postJson(route('weddings.events.store', $wedding), ['title' => 'Denied', 'expected_cycle' => eventCycle($wedding)])->assertForbidden();
    $foreign = Event::factory()->create();
    $this->actingAs($user)->get(route('weddings.events.show', [$wedding, $foreign]))->assertNotFound();
    $wedding->update(['onboarding_status' => null]);
    $this->get(route('weddings.events.show', [$wedding, $event]))->assertForbidden();
});

test('HTTP Rundown scheduling rescheduling cancellation reopen deletion and restore maintain aggregate versions', function () {
    [$user, $wedding] = eventContext();
    $this->actingAs($user)->post(route('weddings.events.store', $wedding), ['title' => 'Draft', 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $event = Event::sole();
    $this->post(route('weddings.events.rundown-items.store', [$wedding, $event]), ['activity_name' => 'Opening', 'expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $child = $event->rundownItems()->sole();
    $this->post(route('weddings.events.schedule', [$wedding, $event]), eventInput(['expected_version' => 1, 'expected_cycle' => eventCycle($wedding)]))->assertRedirect();
    $this->patch(route('weddings.events.rundown-items.update', [$wedding, $event, $child]), ['expected_version' => 2, 'expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T11:00'])->assertRedirect();
    $this->post(route('weddings.events.reschedule', [$wedding, $event]), ['expected_version' => 3, 'expected_cycle' => eventCycle($wedding), 'end_at' => '2027-01-15T11:30', 'rundown_items' => [['id' => $child->id, 'start_at' => '2027-01-15T10:00', 'end_at' => '2027-01-15T11:30']]])->assertRedirect();
    $this->post(route('weddings.events.cancel', [$wedding, $event]), ['expected_version' => 4, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $this->post(route('weddings.events.reopen', [$wedding, $event]), ['expected_version' => 5, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $this->delete(route('weddings.events.destroy', [$wedding, $event]), ['expected_version' => 6, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true])->assertRedirect()->assertInertiaFlash('event_feedback.result', 'soft_deleted');
    $this->get(route('weddings.events.show', [$wedding, $event]))->assertNotFound();
    $this->post(route('weddings.events.restore', [$wedding, $event->id]), ['expected_version' => 7, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $this->delete(route('weddings.events.rundown-items.destroy', [$wedding, $event, $child]), ['expected_version' => 8, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true])->assertRedirect();
    $this->delete(route('weddings.events.destroy', [$wedding, $event]), ['expected_version' => 9, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true])->assertRedirect()->assertInertiaFlash('event_feedback.result', 'hard_deleted');
    $this->assertDatabaseMissing('events', ['id' => $event->id]);
    $this->assertModelMissing($child);
});

test('HTTP mutation routes all enforce ready parent and member restrictions', function (string $operation, string $restriction) {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create(['status' => $operation === 'reopen' ? 'Cancelled' : ($operation === 'cancel' ? 'Scheduled' : 'Draft'), 'start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    $child = RundownItem::factory()->for($event)->create();
    if ($operation === 'restore') {
        $event->delete();
    }
    if ($restriction === 'member') {
        WeddingMember::where('user_id', $user->id)->update(['role' => 'member']);
    }
    if ($restriction === 'cancelled') {
        $wedding->update(['status' => 'Cancelled']);
    }
    if ($restriction === 'incomplete') {
        $wedding->update(['onboarding_status' => null]);
    }
    $this->actingAs($user);
    $data = ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding), 'confirmed' => true, 'title' => 'Denied', 'activity_name' => 'Denied'];
    $route = $operation === 'create' ? route('weddings.events.store', $wedding)
        : route('weddings.events.'.match ($operation) {
            'delete' => 'destroy', 'child-create' => 'rundown-items.store', 'child-update' => 'rundown-items.update', 'child-delete' => 'rundown-items.destroy', default => $operation
        }, [$wedding, $event->id, ...(in_array($operation, ['child-update', 'child-delete'], true) ? [$child->id] : [])]);
    $method = match ($operation) {
        'delete', 'child-delete' => 'DELETE', 'update', 'child-update' => 'PATCH', default => 'POST'
    };
    $this->json($method, $route, $data)->assertForbidden();
    $this->assertDatabaseHas('events', ['id' => $event->id, 'lock_version' => 0]);
    $this->assertDatabaseCount('events', 1);
})->with(['create', 'update', 'schedule', 'reschedule', 'cancel', 'reopen', 'delete', 'restore', 'child-create', 'child-update', 'child-delete'])->with(['member', 'cancelled', 'incomplete']);

test('HTTP validation and persistence errors are native sanitized and never report false success', function () {
    [$user, $wedding] = eventContext();
    $this->actingAs($user)->postJson(route('weddings.events.store', $wedding), ['intent' => 'schedule', 'expected_cycle' => eventCycle($wedding)])->assertUnprocessable()->assertJsonValidationErrors(['title', 'start_at', 'end_at', 'location']);
    Event::creating(function () {
        throw new RuntimeException('private SQL fixture detail');
    });
    try {
        $response = $this->postJson(route('weddings.events.store', $wedding), ['title' => 'Fails', 'expected_cycle' => eventCycle($wedding)]);
        $response->assertUnprocessable()->assertJsonValidationErrors('event');
        expect($response->getContent())->not->toContain('private SQL fixture detail');
    } finally {
        Event::flushEventListeners();
    }
    $this->assertDatabaseCount('events', 0);
    $this->getJson(route('weddings.events.index', ['wedding' => $wedding, 'per_page' => 101, 'status' => 'Invented']))->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'status']);
    $this->actingAs(User::factory()->unverified()->create())->get(route('weddings.events.index', $wedding))->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->deactivatedAt(now()->subDay())->create())->get(route('weddings.events.index', $wedding))->assertRedirect(route('account.reactivate.show'));
});
