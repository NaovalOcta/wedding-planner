<?php

use App\Actions\Tasks\UpdateTask;
use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

function completionContext(string $status, ?string $timestamp = null): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id]);
    $task = Task::factory()->for($wedding)->create(['status' => $status, 'completed_at' => $timestamp]);

    return [$user, $wedding, $task];
}

test('non completed entry sets server completion time including cancelled', function (string $status) {
    $this->travelTo('2026-10-02 12:00:00');
    [$user, $wedding, $task] = completionContext($status);
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'completed'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed', 'completed_at' => '2026-10-02 12:00:00']);
})->with(['todo', 'in_progress', 'cancelled']);

test('leaving completed retains historical timestamp', function (string $status) {
    $this->travelTo('2026-10-02 12:00:00');
    [$user, $wedding, $task] = completionContext('completed', '2026-10-01 11:00:00');
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => $status])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => $status, 'completed_at' => '2026-10-01 11:00:00']);
})->with(['todo', 'in_progress', 'cancelled']);

test('non completed changes do not create a completion timestamp', function () {
    [$user, $wedding, $task] = completionContext('todo');
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'in_progress'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress', 'completed_at' => null]);
});

test('completed same status and omitted status edits preserve timestamps including null', function (?string $timestamp) {
    [$user, $wedding, $task] = completionContext('completed', $timestamp);
    $checklist = Checklist::factory()->for($wedding)->create();
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'completed'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'completed_at' => $timestamp]);
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1',
        'title' => 'Edited', 'description' => 'Edited', 'due_date' => '2020-01-01', 'priority' => 'high', 'checklist_id' => $checklist->id,
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'completed', 'priority' => 'high', 'completed_at' => $timestamp, 'checklist_id' => $checklist->id]);
    $this->get(route('weddings.tasks.show', [$wedding, $task]))->assertRedirect(route('weddings.tasks.index', $wedding));
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'completed_at' => $timestamp]);
})->with([null, '2026-10-01 11:00:00']);

test('reentry into completed replaces completion time and handles created completed null', function (?string $timestamp) {
    [$user, $wedding, $task] = completionContext('completed', $timestamp);
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'in_progress'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'completed_at' => $timestamp]);
    $this->travelTo('2026-10-03 12:00:00');
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'status' => 'completed'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'completed_at' => '2026-10-03 12:00:00']);
})->with([null, '2026-10-01 11:00:00']);

test('update compares current persisted status instead of stale task instance', function () {
    [$user, $wedding, $task] = completionContext('todo');
    Task::query()->whereKey($task->id)->update(['status' => 'completed', 'completed_at' => '2026-10-01 11:00:00']);
    $this->travelTo('2026-10-02 12:00:00');
    app(UpdateTask::class)->handle($user, $wedding, $task, ['status' => 'completed']);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'completed_at' => '2026-10-01 11:00:00']);
});
