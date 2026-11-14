<?php

use App\Models\Checklist;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

function capacityContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);

    return [$user, $wedding];
}

test('incoming task writes enforce total capacity while same parent edits and move out remain allowed', function (int $count) {
    [$user, $wedding] = capacityContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count($count)->create(['status' => 'cancelled']);
    $input = ['expected_cycle' => '1', 'title' => 'New', 'status' => 'todo', 'priority' => 'low', 'due_date' => '2026-11-01', 'checklist_id' => (string) $checklist->id];
    $response = $this->actingAs($user)->post(route('weddings.tasks.store', $wedding), $input);
    if ($count === 49) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertSessionHasErrors('checklist_id');
    }
    expect($checklist->tasks()->count())->toBe($count === 49 ? 50 : $count);
    $task = $checklist->tasks()->first();
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Edited', 'checklist_id' => (string) $checklist->id])->assertSessionHasNoErrors();
    $this->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => null])->assertSessionHasNoErrors();
    expect($task->fresh()->checklist_id)->toBeNull();
})->with([49, 50, 51]);

test('failed reassignment preserves title status history and grouping', function () {
    [$user, $wedding] = capacityContext();
    $checklist = Checklist::factory()->for($wedding)->create();
    Task::factory()->grouped($checklist)->count(50)->create();
    $task = Task::factory()->for($wedding)->create(['status' => 'todo']);
    $original = $task->fresh()->getAttributes();
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'title' => 'Changed', 'status' => 'completed', 'checklist_id' => (string) $checklist->id])->assertSessionHasErrors('checklist_id');
    expect($task->fresh()->getAttributes())->toBe($original);
});

test('unsupported grouping IDs fail validation instead of overflowing', function (mixed $id) {
    [$user, $wedding] = capacityContext();
    $task = Task::factory()->for($wedding)->create();
    $this->actingAs($user)->patch(route('weddings.tasks.update', [$wedding, $task]), ['expected_cycle' => '1', 'checklist_id' => $id])->assertSessionHasErrors('checklist_id');
    expect($task->fresh()->checklist_id)->toBeNull();
})->with(['9223372036854775808', '01', '1e3']);
