<?php

namespace App\Policies;

use App\Models\RecurrenceGroup;
use App\Models\User;

class RecurrenceGroupPolicy
{
    public function __construct(private WeddingPolicy $weddingPolicy) {}

    public function view(User $user, RecurrenceGroup $group): bool
    {
        $wedding = RecurrenceGroup::query()->find($group->id)?->wedding()->first();

        return $wedding !== null && $this->weddingPolicy->view($user, $wedding);
    }

    public function delete(User $user, RecurrenceGroup $group): bool
    {
        $wedding = RecurrenceGroup::query()->find($group->id)?->wedding()->first();

        return $wedding !== null && $this->weddingPolicy->update($user, $wedding);
    }
}
