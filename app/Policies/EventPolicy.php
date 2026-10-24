<?php

namespace App\Policies;

use App\Actions\Events\DetermineEventLifecycleStatus;
use App\Actions\Events\ResolveEventMembership;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EventPolicy
{
    public function __construct(private ResolveEventMembership $membership, private DetermineEventLifecycleStatus $lifecycle) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        $wedding = Wedding::query()->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->find($wedding->id);
        if ($wedding === null || $wedding->onboarding_status !== 'completed'
            || ! in_array($wedding->status, ['Planning', 'In Progress', 'Completed', 'Cancelled'], true)) {
            return false;
        }

        return (new WeddingPolicy($this->membership))->view($user, $wedding);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        $current = Wedding::query()->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->find($wedding->id);

        return $current !== null && $this->viewAny($user, $current) && $current->status !== 'Cancelled'
            && (new WeddingPolicy($this->membership))->update($user, $current);
    }

    public function viewDeleted(User $user, Wedding $wedding): bool
    {
        return $this->viewAny($user, $wedding) && $this->membership->handle($user, $wedding)?->role === 'owner';
    }

    public function view(User $user, Event $event): bool
    {
        $current = Event::withTrashed()->find($event->id);
        $wedding = $current?->wedding;

        return $wedding !== null && ($current->trashed() ? $this->viewDeleted($user, $wedding) : $this->viewAny($user, $wedding));
    }

    public function update(User $user, Event $event): bool
    {
        $current = Event::query()->find($event->id);

        return $current !== null && $current->wedding !== null && $this->create($user, $current->wedding)
            && in_array($this->lifecycle->handle($current, CarbonImmutable::now('UTC')), [EventStatus::Draft, EventStatus::Scheduled], true);
    }

    public function delete(User $user, Event $event): bool
    {
        $current = Event::query()->find($event->id);

        return $current?->wedding !== null && $this->create($user, $current->wedding);
    }

    public function restore(User $user, Event $event): bool
    {
        $current = Event::onlyTrashed()->find($event->id);

        return $current?->wedding !== null && $this->create($user, $current->wedding);
    }

    public function schedule(User $user, Event $event): bool
    {
        return $this->update($user, $event) && Event::find($event->id)?->status === EventStatus::Draft;
    }

    public function cancel(User $user, Event $event): bool
    {
        return $this->update($user, $event) && Event::find($event->id)?->status === EventStatus::Scheduled;
    }

    public function reopen(User $user, Event $event): bool
    {
        return $this->delete($user, $event) && Event::find($event->id)?->status === EventStatus::Cancelled;
    }
}
