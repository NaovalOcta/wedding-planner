<?php

namespace App\Policies;

use App\Models\RundownItem;
use App\Models\User;

class RundownItemPolicy
{
    public function __construct(private EventPolicy $events) {}

    public function view(User $user, RundownItem $item): bool
    {
        $event = RundownItem::find($item->id)?->event;

        return $event !== null && $this->events->view($user, $event);
    }

    public function update(User $user, RundownItem $item): bool
    {
        $event = RundownItem::find($item->id)?->event;

        return $event !== null && $this->events->update($user, $event);
    }

    public function delete(User $user, RundownItem $item): bool
    {
        return $this->update($user, $item);
    }
}
