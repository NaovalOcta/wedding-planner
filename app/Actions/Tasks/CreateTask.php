<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateTask
{
    /** @param array{title?: string, description?: string|null, due_date?: string, status?: string, priority?: string, checklist_id?: int|null} $validatedData */
    public function handle(User $user, Wedding $wedding, array $validatedData): Task
    {
        return DB::transaction(function () use ($user, $wedding, $validatedData): Task {
            $parent = Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('create', [Task::class, $parent]);
            $checklistId = $validatedData['checklist_id'] ?? null;
            if ($checklistId !== null && $parent->checklists()->whereKey($checklistId)->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['checklist_id' => __('The selected checklist id is invalid.')]);
            }
            if ($checklistId !== null) {
                app(EnsureChecklistCapacity::class)->handle($parent, (int) $checklistId);
            }
            $task = $parent->tasks()->make($validatedData);
            $task->completed_at = null;
            $task->save();

            return $task;
        });
    }
}
