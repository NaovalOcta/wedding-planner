<?php

use App\Actions\Weddings\DetermineWeddingLifecycleStatus;
use App\Actions\Weddings\SyncWeddingLifecycle;
use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

test('synchronizes active wedding to Planning when current date is before start date', function () {
    Carbon::setTestNow('2026-09-22');

    $wedding = Wedding::factory()->create([
        'status' => 'In Progress',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(1);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Planning',
    ]);
});

test('synchronizes active wedding to In Progress when current date is on start date', function () {
    Carbon::setTestNow('2026-10-01');

    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(1);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
    ]);
});

test('synchronizes active wedding to In Progress during date range', function () {
    Carbon::setTestNow('2026-10-02');

    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(1);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
    ]);
});

test('synchronizes active wedding to In Progress on end date boundary', function () {
    Carbon::setTestNow('2026-10-03');

    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(1);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
    ]);
});

test('synchronizes active wedding to Completed when current date is past end date', function () {
    Carbon::setTestNow('2026-10-04');

    $wedding = Wedding::factory()->create([
        'status' => 'In Progress',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(1);

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'Completed',
    ]);
});

test('synchronizes single-day wedding lifecycle transitions correctly', function () {
    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-10',
        'wedding_end_date' => '2026-10-10',
    ]);

    $action = app(SyncWeddingLifecycle::class);

    Carbon::setTestNow('2026-10-09');
    expect($action->handle())->toBe(0);
    expect($wedding->fresh()->status)->toBe('Planning');

    Carbon::setTestNow('2026-10-10');
    expect($action->handle())->toBe(1);
    expect($wedding->fresh()->status)->toBe('In Progress');

    Carbon::setTestNow('2026-10-11');
    expect($action->handle())->toBe(1);
    expect($wedding->fresh()->status)->toBe('Completed');
});

test('never modifies Cancelled weddings regardless of date', function () {
    Carbon::setTestNow('2026-10-02');

    $activeRangeCancelled = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $pastCancelled = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-09-01',
        'wedding_end_date' => '2026-09-03',
    ]);

    $futureCancelled = Wedding::factory()->create([
        'status' => 'Cancelled',
        'wedding_date' => '2026-12-01',
        'wedding_end_date' => '2026-12-03',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(0);

    expect($activeRangeCancelled->fresh()->status)->toBe('Cancelled');
    expect($pastCancelled->fresh()->status)->toBe('Cancelled');
    expect($futureCancelled->fresh()->status)->toBe('Cancelled');
});

test('never modifies soft deleted weddings', function () {
    Carbon::setTestNow('2026-10-02');

    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $wedding->delete();

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(0);

    $freshWedding = Wedding::withTrashed()->find($wedding->id);
    expect($freshWedding->status)->toBe('Planning');
    expect($freshWedding->trashed())->toBeTrue();
});

test('is idempotent when statuses already match', function () {
    Carbon::setTestNow('2026-09-22');

    $wedding1 = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-01',
        'wedding_end_date' => '2026-10-03',
    ]);

    $wedding2 = Wedding::factory()->create([
        'status' => 'In Progress',
        'wedding_date' => '2026-09-20',
        'wedding_end_date' => '2026-09-25',
    ]);

    $wedding3 = Wedding::factory()->create([
        'status' => 'Completed',
        'wedding_date' => '2026-09-01',
        'wedding_end_date' => '2026-09-05',
    ]);

    $updatedCount = app(SyncWeddingLifecycle::class)->handle();

    expect($updatedCount)->toBe(0);

    expect($wedding1->fresh()->status)->toBe('Planning');
    expect($wedding2->fresh()->status)->toBe('In Progress');
    expect($wedding3->fresh()->status)->toBe('Completed');
});

test('artisan command synchronizes wedding lifecycles successfully', function () {
    Carbon::setTestNow('2026-09-22');

    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-09-20',
        'wedding_end_date' => '2026-09-25',
    ]);

    $this->artisan('weddings:sync-lifecycle')
        ->expectsOutput('Successfully synchronized wedding lifecycles. 1 wedding(s) updated.')
        ->assertSuccessful();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
    ]);
});

test('artisan command supports custom date option', function () {
    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-11-01',
        'wedding_end_date' => '2026-11-03',
    ]);

    $this->artisan('weddings:sync-lifecycle', ['--date' => '2026-11-02'])
        ->expectsOutput('Successfully synchronized wedding lifecycles. 1 wedding(s) updated.')
        ->assertSuccessful();

    $this->assertDatabaseHas('weddings', [
        'id' => $wedding->id,
        'status' => 'In Progress',
    ]);
});

test('scheduler registers lifecycle synchronization daily at 00:01', function () {
    $schedule = app(Schedule::class);

    $scheduledEvent = collect($schedule->events())->first(function ($event) {
        return str_contains((string) $event->command, 'weddings:sync-lifecycle');
    });

    expect($scheduledEvent)->not->toBeNull();
    expect($scheduledEvent->expression)->toBe('1 0 * * *');
});

test('wedding schedule uses Jakarta while account retention remains UTC', function () {
    $events = collect(app(Schedule::class)->events());
    $weddings = $events->filter(fn ($event) => str_contains((string) $event->command, 'weddings:sync-lifecycle'));
    $accounts = $events->filter(fn ($event) => str_contains((string) $event->command, 'accounts:delete-expired'));

    expect(config('app.timezone'))->toBe('UTC');
    expect($weddings)->toHaveCount(1);
    expect($weddings->first()->timezone)->toBe('Asia/Jakarta');
    expect($accounts)->toHaveCount(1);
    expect($accounts->first()->timezone)->toBe('UTC');
    expect($accounts->first()->expression)->toBe('0 * * * *');
    expect($accounts->first()->withoutOverlapping)->toBeTrue();
});

test('lifecycle synchronization follows the Jakarta date at the UTC boundary', function (string $instant, string $status) {
    $this->travelTo(Carbon::parse($instant, 'UTC'));
    $wedding = Wedding::factory()->create([
        'status' => 'Planning',
        'wedding_date' => '2026-10-17',
        'wedding_end_date' => '2026-10-17',
    ]);

    $this->artisan('weddings:sync-lifecycle')->assertSuccessful();

    expect($wedding->fresh()->status)->toBe($status);
})->with([
    'before Jakarta midnight' => ['2026-10-16 16:59:59', 'Planning'],
    'Jakarta midnight' => ['2026-10-16 17:00:00', 'In Progress'],
    'after wedding ends in Jakarta' => ['2026-10-17 17:00:00', 'Completed'],
]);

test('explicit lifecycle instants are interpreted in Jakarta', function () {
    $resolver = app(DetermineWeddingLifecycleStatus::class);

    expect($resolver->handle('2026-10-17', '2026-10-17', Carbon::parse('2026-10-16 17:00:00', 'UTC')))
        ->toBe('In Progress');
});

test('wedding scheduler preserves manual task status priority and completion timestamp', function () {
    $this->travelTo('2026-10-02');
    $wedding = Wedding::factory()->create(['status' => 'Planning', 'wedding_date' => '2026-09-01', 'wedding_end_date' => '2026-09-02']);
    $tasks = Task::factory()->for($wedding)->count(4)->sequence(
        ['status' => 'todo', 'priority' => 'low', 'completed_at' => null],
        ['status' => 'in_progress', 'priority' => 'medium', 'completed_at' => '2026-09-01 12:00:00'],
        ['status' => 'completed', 'priority' => 'high', 'completed_at' => null],
        ['status' => 'cancelled', 'priority' => 'low', 'completed_at' => '2026-09-01 12:00:00'],
    )->create();
    $original = $tasks->map(fn (Task $task): array => $task->fresh()->getAttributes())->all();

    $this->artisan('weddings:sync-lifecycle')->assertSuccessful();
    expect($wedding->fresh()->status)->toBe('Completed');
    expect($tasks->map(fn (Task $task): array => $task->fresh()->getAttributes())->all())->toBe($original);
});
