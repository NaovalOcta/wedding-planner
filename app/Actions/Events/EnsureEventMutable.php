<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class EnsureEventMutable
{
    public function __construct(private DetermineEventLifecycleStatus $lifecycle) {}

    public function handle(Event $event, CarbonImmutable $now): void
    {
        if ($event->trashed() || ! in_array($this->lifecycle->handle($event, $now), [EventStatus::Draft, EventStatus::Scheduled], true)) {
            throw ValidationException::withMessages(['event' => __('This Event is read-only in its current lifecycle.')]);
        }
    }
}
