<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelEvent
{
    public function __construct(private WithEventLock $lock, private DetermineEventLifecycleStatus $lifecycle, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): Event
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now) use ($data): Event {
            assert($current !== null);
            if ($this->lifecycle->handle($current, $now) !== EventStatus::Scheduled) {
                throw ValidationException::withMessages(['event' => __('Only an unended Scheduled Event can be cancelled.')]);
            }
            Validator::make($data, ['cancellation_reason' => ['nullable', 'string']])->validate();
            $current->status = EventStatus::Cancelled;
            $current->cancellation_reason = isset($data['cancellation_reason']) && trim($data['cancellation_reason']) !== '' ? trim($data['cancellation_reason']) : null;

            return $this->commit->handle($current);
        });
    }
}
