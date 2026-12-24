<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class UpdateEvent
{
    public function __construct(private WithEventLock $lock, private EnsureEventMutable $mutable, private ValidateEventData $validate, private ValidateRundownData $rundown, private ConfirmEventWarnings $confirm, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data, bool $schedule = false): Event
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now, User $actor) use ($data, $schedule): Event {
            assert($current !== null);
            $this->mutable->handle($current, $now);
            if ($schedule && $current->status !== EventStatus::Draft) {
                throw ValidationException::withMessages(['event' => __('Only a Draft Event can be scheduled.')]);
            }
            $scheduled = $schedule || $current->status === EventStatus::Scheduled;
            $values = $this->validate->handle($data, $current, $scheduled, $now);
            $current->fill($values);
            if ($schedule) {
                $current->status = EventStatus::Scheduled;
            }
            $items = [];
            foreach ($current->rundownItems()->orderBy('id')->lockForUpdate()->get() as $item) {
                $items[] = $this->rundown->handle(['id' => $item->id, 'activity_name' => $item->activity_name, 'description' => $item->description, 'start_at' => $item->start_at, 'end_at' => $item->end_at], $current, 'rundown_items.'.$item->id.'.');
            }
            $this->confirm->handle($actor, $root, $current, $schedule ? 'schedule' : 'update', $items, $data, $now);

            return $this->commit->handle($current);
        });
    }
}
