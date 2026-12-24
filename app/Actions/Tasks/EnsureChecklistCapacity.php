<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\Wedding;
use Illuminate\Validation\ValidationException;

class EnsureChecklistCapacity
{
    public function handle(Wedding $wedding, int $checklistId): void
    {
        $tasks = Task::query()->where('checklist_id', $checklistId)
            ->orderBy('id')->lockForUpdate()->get(['id', 'wedding_id']);

        if ($tasks->contains(fn (Task $task): bool => $task->wedding_id !== $wedding->id)) {
            throw ValidationException::withMessages(['checklist_id' => __('Checklist ownership integrity could not be verified.')]);
        }

        if ($tasks->count() >= 50) {
            throw ValidationException::withMessages(['checklist_id' => __('The checklist already contains the maximum number of tasks.')]);
        }
    }
}
