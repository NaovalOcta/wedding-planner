<?php

use App\Models\Task;
use Carbon\CarbonInterface;

test('standalone task factory preserves nullable links and date casts', function () {
    $task = Task::factory()->create(['due_date' => '2027-05-01', 'completed_at' => '2027-04-30 12:34:56']);
    expect($task->checklist)->toBeNull();
    expect($task->event_id)->toBeNull();
    expect($task->due_date)->toBeInstanceOf(CarbonInterface::class);
    expect($task->due_date->format('Y-m-d'))->toBe('2027-05-01');
    expect($task->completed_at->format('Y-m-d H:i:s'))->toBe('2027-04-30 12:34:56');
    expect($task->wedding->tasks->modelKeys())->toBe([$task->id]);
});
