<?php

namespace App\Actions\Events;

use App\Models\Event;
use RuntimeException;

class CommitEventAggregate
{
    public function handle(Event $event): Event
    {
        if ($event->exists) {
            $event->lock_version++;
        }
        if (! $event->save()) {
            throw new RuntimeException('Event aggregate persistence was refused.');
        }

        return $event->refresh();
    }
}
