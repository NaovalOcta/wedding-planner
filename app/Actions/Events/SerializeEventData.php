<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;

class SerializeEventData
{
    public function __construct(private DetermineEventLifecycleStatus $lifecycle) {}

    /** @return array<string, mixed> */
    public function handle(Event $event, CarbonImmutable $now, bool $owner, bool $parentMutable): array
    {
        $status = $this->lifecycle->handle($event, $now);
        $manage = $owner && $parentMutable;
        $active = ! $event->trashed();
        $mutable = $manage && $active && in_array($status, [EventStatus::Draft, EventStatus::Scheduled], true);

        return ['id' => $event->id, 'title' => $event->title, 'description' => $event->description,
            'start_at' => $event->start_at?->setTimezone('Asia/Jakarta')->toIso8601String(), 'end_at' => $event->end_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
            'location' => $event->location, 'status' => $status->value, 'persisted_status' => $event->status->value, 'cancellation_reason' => $event->cancellation_reason,
            'deleted_at' => $event->deleted_at?->setTimezone('Asia/Jakarta')->toIso8601String(), 'version' => $event->lock_version,
            'permissions' => ['view_deleted' => $owner, 'create' => $manage, 'update' => $mutable, 'schedule' => $mutable && $status === EventStatus::Draft,
                'cancel' => $mutable && $status === EventStatus::Scheduled, 'reopen' => $manage && $active && $status === EventStatus::Cancelled,
                'delete' => $manage && $active, 'restore' => $manage && ! $active, 'manage_rundown' => $mutable]];
    }
}
