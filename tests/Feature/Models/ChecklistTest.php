<?php

use App\Models\Checklist;
use App\Models\Task;

test('checklist navigates its wedding and grouped tasks', function () {
    $checklist = Checklist::factory()->create();
    $task = Task::factory()->grouped($checklist)->create();
    expect($checklist->wedding->checklists->modelKeys())->toBe([$checklist->id]);
    expect($checklist->tasks->modelKeys())->toBe([$task->id]);
    expect($task->checklist->is($checklist))->toBeTrue();
    expect($task->wedding->is($checklist->wedding))->toBeTrue();
    expect($checklist->fresh()->title)->toBeString();
    expect($checklist->fresh()->toArray())->not->toHaveKey('name');
});
