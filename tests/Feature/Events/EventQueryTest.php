<?php

use App\Actions\Events\ListEvents;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Fixtures/EventContext.php';
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    useInertiaTestingView();
});

test('effective status filters and pagination expose current lifecycle without database mutation', function () {
    [$user, $wedding] = eventContext();
    $due = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 05:00:00']);
    Event::factory()->count(2)->for($wedding)->create(['status' => EventStatus::Completed]);
    Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 06:00:00', 'end_at' => '2027-01-15 07:00:00']);
    $page = app(ListEvents::class)->handle($user, $wedding, ['status' => 'Completed', 'per_page' => 2])['events'];
    expect($page->total())->toBe(3);
    expect($page->perPage())->toBe(2);
    $this->assertDatabaseHas('events', ['id' => $due->id, 'status' => 'Scheduled', 'lock_version' => 0]);
    expect(app(ListEvents::class)->handle($user, $wedding, ['status' => 'Scheduled'])['events']->total())->toBe(1);
});

test('deleted surfaces are owner only and ready cancelled Wedding grants reads with no mutation capabilities', function () {
    [$user, $wedding] = eventContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $event = Event::factory()->for($wedding)->create();
    RundownItem::factory()->for($event)->create();
    $event->delete();
    $url = route('weddings.events.deleted.show', [$wedding, $event->id]);
    $this->actingAs($member)->get($url)->assertForbidden();
    $this->get(route('weddings.events.index', ['wedding' => $wedding, 'deleted' => 'only']))->assertForbidden();
    $wedding->update(['status' => 'Cancelled']);
    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page->component('events/show', false)->where('event.permissions.restore', false)->where('event.permissions.view_deleted', true)->where('event.permissions.manage_rundown', false));
    $this->postJson(route('weddings.events.restore', [$wedding, $event->id]), ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertForbidden();
    $this->actingAs($member)->get($url)->assertForbidden();
    $wedding->update(['status' => 'Planning']);
    $this->actingAs($user)->post(route('weddings.events.restore', [$wedding, $event->id]), ['expected_version' => 0, 'expected_cycle' => eventCycle($wedding)])->assertRedirect();
    $this->assertDatabaseHas('events', ['id' => $event->id, 'deleted_at' => null, 'lock_version' => 1]);
    $this->get($url)->assertNotFound();
    $wedding->delete();
    $this->get(route('weddings.events.show', [$wedding->id, $event->id]))->assertNotFound();
});

test('list and detail combine rundown warnings from current persisted activities', function () {
    [$user, $wedding] = eventContext();
    $event = Event::factory()->for($wedding)->create();
    RundownItem::factory()->count(2)->for($event)->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 04:00:00']);
    $list = app(ListEvents::class)->handle($user, $wedding)['events']->items();
    expect(array_column($list[0]['warnings'], 'code'))->toContain('rundown_overlap');
    expect(array_column(app(ListEvents::class)->detail($user, $wedding, $event)['warnings'], 'code'))->toContain('rundown_overlap');
});
