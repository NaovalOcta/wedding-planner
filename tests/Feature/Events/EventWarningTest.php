<?php

use App\Actions\Events\CreateEvent;
use App\Actions\Events\EvaluateEventWarnings;
use App\Exceptions\EventConflict;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

require_once __DIR__.'/../../Fixtures/EventContext.php';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC'));
});

test('requires fresh combined warning acknowledgment without partial persistence', function () {
    [$owner, $wedding] = eventContext();
    $peer = Event::factory()->for($wedding)->create(['start_at' => '2027-01-17 03:00:00', 'end_at' => '2027-01-17 06:00:00']);
    $input = eventInput(['expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-17T10:00', 'end_at' => '2027-01-17T12:00']);
    try {
        app(CreateEvent::class)->handle($owner, $wedding, $input);
        $this->fail('Confirmation was not requested.');
    } catch (EventWarningConfirmationRequired $preview) {
        expect(array_column($preview->warnings, 'code'))->toBe(['event_overlap', 'outside_wedding_range']);
        $fingerprint = $preview->fingerprint;
    }
    $this->assertDatabaseCount('events', 1);
    $peer->lock_version = 1;
    $peer->save();
    try {
        app(CreateEvent::class)->handle($owner, $wedding, [...$input, 'acknowledged_warning_fingerprint' => $fingerprint]);
        $this->fail('Stale confirmation was accepted.');
    } catch (EventWarningConfirmationRequired $refreshed) {
        expect($refreshed->fingerprint)->not->toBe($fingerprint);
    }
    $saved = app(CreateEvent::class)->handle($owner, $wedding, [...$input, 'acknowledged_warning_fingerprint' => $refreshed->fingerprint]);
    $this->assertModelExists($saved);
});

test('evaluates eligible comparator statuses and half open boundaries without foreign leakage', function (string $status, bool $deleted, bool $foreign, string $end, bool $overlap) {
    [$user, $wedding] = eventContext();
    $peer = Event::factory()->create(['wedding_id' => $foreign ? Wedding::factory() : $wedding->id, 'status' => $status, 'start_at' => '2027-01-15 02:00:00', 'end_at' => $end]);
    if ($deleted) {
        $peer->delete();
    }
    $proposed = new Event;
    $proposed->forceFill(['title' => 'Proposed', 'status' => 'Draft', 'start_at' => CarbonImmutable::parse('2027-01-15T03:00:00Z'), 'end_at' => CarbonImmutable::parse('2027-01-15T05:00:00Z')]);
    $evaluator = app(EvaluateEventWarnings::class);
    $warnings = $evaluator->handle($wedding, $proposed, $evaluator->comparators($wedding, $proposed, CarbonImmutable::parse('2027-01-15T03:30:00Z')), CarbonImmutable::parse('2027-01-15T03:30:00Z'));
    expect(in_array('event_overlap', array_column($warnings, 'code'), true))->toBe($overlap);
})->with([
    ['Draft', false, false, '2027-01-15 04:00:00', true],
    ['Scheduled', false, false, '2027-01-15 04:00:00', true],
    ['Scheduled', false, false, '2027-01-15 03:30:00', false],
    ['Completed', false, false, '2027-01-15 04:00:00', false],
    ['Cancelled', false, false, '2027-01-15 04:00:00', false],
    ['Draft', true, false, '2027-01-15 04:00:00', false],
    ['Draft', false, true, '2027-01-15 04:00:00', false],
    ['Draft', false, false, '2027-01-15 03:00:00', false],
]);

test('uses Jakarta calendar midnight and exclusive next day end for Wedding range warnings', function (string $start, string $end, bool $outside) {
    [$user, $wedding] = eventContext();
    $wedding->update(['wedding_end_date' => '2027-01-15']);
    $proposed = new Event;
    $proposed->forceFill(['title' => 'Boundary', 'status' => 'Draft', 'start_at' => CarbonImmutable::parse($start, 'UTC'), 'end_at' => CarbonImmutable::parse($end, 'UTC')]);
    $evaluator = app(EvaluateEventWarnings::class);
    $warnings = $evaluator->handle($wedding, $proposed, new Collection, CarbonImmutable::now('UTC'));
    expect(in_array('outside_wedding_range', array_column($warnings, 'code'), true))->toBe($outside);
})->with([
    ['2027-01-14 17:00:00', '2027-01-15 17:00:00', false],
    ['2027-01-14 16:59:59', '2027-01-15 17:00:00', true],
    ['2027-01-14 17:00:00', '2027-01-15 17:00:01', true],
]);

test('temporal comparator expiry invalidates a preview without any stored version change', function () {
    [$user, $wedding] = eventContext();
    $this->travelTo(CarbonImmutable::parse('2027-01-15T05:00:00Z'));
    $peer = Event::factory()->for($wedding)->scheduled()->create(['start_at' => '2027-01-15 03:00:00', 'end_at' => '2027-01-15 06:00:00']);
    $input = eventInput(['expected_cycle' => eventCycle($wedding), 'start_at' => '2027-01-15T12:30:00', 'end_at' => '2027-01-15T13:30:00']);
    try {
        app(CreateEvent::class)->handle($user, $wedding, $input);
        $this->fail('Expected confirmation.');
    } catch (EventWarningConfirmationRequired $preview) {
        $fingerprint = $preview->fingerprint;
    }
    $this->travelTo(CarbonImmutable::parse('2027-01-15T06:00:00Z'));
    expect(fn () => app(CreateEvent::class)->handle($user, $wedding, [...$input, 'acknowledged_warning_fingerprint' => $fingerprint]))->toThrow(EventConflict::class);
    $this->assertDatabaseCount('events', 1);
    $this->assertDatabaseHas('events', ['id' => $peer->id, 'lock_version' => 0, 'status' => 'Scheduled']);
});
