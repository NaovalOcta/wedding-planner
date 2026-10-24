<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class DetermineEventLifecycleStatus
{
    public function handle(Event $event, CarbonImmutable $now): EventStatus
    {
        if ($event->status !== EventStatus::Scheduled) {
            return $event->status;
        }
        if ($event->start_at === null || $event->end_at === null || $event->end_at <= $event->start_at) {
            throw ValidationException::withMessages(['event' => __('The Event schedule requires integrity review.')]);
        }

        return $event->end_at <= $now ? EventStatus::Completed : EventStatus::Scheduled;
    }
}
