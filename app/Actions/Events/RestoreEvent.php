<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use RuntimeException;

class RestoreEvent
{
    public function __construct(private WithEventLock $lock, private DetermineEventLifecycleStatus $lifecycle) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): Event
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now): Event {
            assert($current !== null);
            $current->status = $this->lifecycle->handle($current, $now);
            $current->lock_version++;
            if (! $current->restore()) {
                throw new RuntimeException('Event restoration was refused.');
            }

            return $current->refresh();
        }, true);
    }
}
