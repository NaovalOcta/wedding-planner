<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;

class ScheduleEvent
{
    public function __construct(private UpdateEvent $update) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): Event
    {
        return $this->update->handle($user, $wedding, $event, $data, true);
    }
}
