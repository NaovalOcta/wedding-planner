<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\Gate;

class TaskPolicy
{
    public function viewAny(User $user, Wedding $wedding): bool
    {
        $parent = Wedding::query()->find($wedding->id);

        return $parent !== null && Gate::forUser($user)->allows('view', $parent);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        $parent = Wedding::query()->find($wedding->id);

        return $parent !== null && Gate::forUser($user)->allows('update', $parent);
    }

    public function view(User $user, Task $task): bool
    {
        $parent = $task->wedding()->first();

        return $parent !== null && Gate::forUser($user)->allows('view', $parent);
    }

    public function update(User $user, Task $task): bool
    {
        $parent = $task->wedding()->first();

        return $parent !== null && Gate::forUser($user)->allows('update', $parent);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }
}
