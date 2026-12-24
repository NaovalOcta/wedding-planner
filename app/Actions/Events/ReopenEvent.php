<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ReopenEvent
{
    public function __construct(private WithEventLock $lock, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): Event
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now): Event {
            assert($current !== null);
            if ($current->status !== EventStatus::Cancelled) {
                throw ValidationException::withMessages(['event' => __('Only a Cancelled Event can be reopened.')]);
            }
            $current->status = EventStatus::Draft;
            $current->cancellation_reason = null;

            return $this->commit->handle($current);
        });
    }
}
