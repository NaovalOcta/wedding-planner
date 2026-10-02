<?php

namespace App\Policies;

use App\Models\Checklist;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\Gate;

class ChecklistPolicy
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

    public function view(User $user, Checklist $checklist): bool
    {
        $parent = $checklist->wedding()->first();

        return $parent !== null && Gate::forUser($user)->allows('view', $parent);
    }

    public function update(User $user, Checklist $checklist): bool
    {
        $parent = $checklist->wedding()->first();

        return $parent !== null && Gate::forUser($user)->allows('update', $parent);
    }

    public function delete(User $user, Checklist $checklist): bool
    {
        return $this->update($user, $checklist);
    }
}
