<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;

class CreateEvent
{
    public function __construct(private WithEventLock $lock, private ValidateEventData $validate, private ConfirmEventWarnings $confirm, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, array $data): Event
    {
        return $this->lock->handle($user, $wedding, null, $data, function (Wedding $root, ?Event $unused, CarbonImmutable $now, User $actor) use ($data): Event {
            $scheduled = ($data['intent'] ?? 'draft') === 'schedule';
            $event = new Event;
            $event->wedding()->associate($root);
            $event->status = $scheduled ? EventStatus::Scheduled : EventStatus::Draft;
            $event->lock_version = 0;
            $event->fill($this->validate->handle($data, null, $scheduled, $now));
            $this->confirm->handle($actor, $root, $event, 'create', [], $data, $now);

            return $this->commit->handle($event);
        });
    }
}
