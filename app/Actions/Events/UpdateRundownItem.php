<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;

class UpdateRundownItem
{
    public function __construct(private WriteRundownItem $write) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, RundownItem $item, array $data): RundownItem
    {
        return $this->write->handle($user, $wedding, $event, $item, $data);
    }
}
