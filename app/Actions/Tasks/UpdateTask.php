<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateTask
{
    /** @param array{title?: string, description?: string|null, due_date?: string, status?: string, priority?: string, checklist_id?: int|null} $validatedData */
    public function handle(User $user, Wedding $wedding, Task $task, array $validatedData): Task
    {
        return DB::transaction(function () use ($user, $wedding, $task, $validatedData): Task {
            $parent = Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('update', $parent);
            $persisted = $parent->tasks()->findOrFail($task->id);
            $checklistId = array_key_exists('checklist_id', $validatedData) ? $validatedData['checklist_id'] : $persisted->checklist_id;
            if ($checklistId !== null && $parent->checklists()->whereKey($checklistId)->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['checklist_id' => __('The selected checklist id is invalid.')]);
            }
            $lockedTask = $parent->tasks()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($checklistId !== null && (int) $checklistId !== $lockedTask->checklist_id) {
                app(EnsureChecklistCapacity::class)->handle($parent, (int) $checklistId);
            }
            $newStatus = $validatedData['status'] ?? $lockedTask->status;
            if ($lockedTask->status !== 'completed' && $newStatus === 'completed') {
                $lockedTask->completed_at = now();
            }
            $lockedTask->fill($validatedData);
            $lockedTask->save();

            return $lockedTask;
        });
    }
}
