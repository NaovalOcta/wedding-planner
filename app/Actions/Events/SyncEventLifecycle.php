<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SyncEventLifecycle
{
    public function __construct(private DetermineEventLifecycleStatus $lifecycle, private CommitEventAggregate $commit) {}

    public function handle(?CarbonImmutable $now = null): int
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc()->startOfSecond();
        $updated = 0;
        $deadline = hrtime(true) + 45_000_000_000;
        Event::query()->where('status', EventStatus::Scheduled->value)
            ->where(fn ($query) => $query->where('end_at', '<=', $now)->orWhereNull('start_at')->orWhereNull('end_at')->orWhereColumn('end_at', '<=', 'start_at'))
            ->chunkById(100, function ($candidates) use ($now, $deadline, &$updated): bool {
                foreach ($candidates as $candidate) {
                    if (hrtime(true) >= $deadline) {
                        return false;
                    }
                    $updated += DB::transaction(function () use ($candidate, $now): int {
                        $wedding = Wedding::query()->lockForUpdate()->find($candidate->wedding_id);
                        if ($wedding === null || $wedding->onboarding_status !== 'completed' || ! in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true)) {
                            return 0;
                        }
                        $event = $wedding->events()->lockForUpdate()->find($candidate->id);
                        if ($event === null || $event->status !== EventStatus::Scheduled) {
                            return 0;
                        }
                        if ($this->lifecycle->handle($event, $now) !== EventStatus::Completed) {
                            return 0;
                        }
                        $event->status = EventStatus::Completed;
                        $this->commit->handle($event);

                        return 1;
                    }, 3);
                }

                return true;
            });

        return $updated;
    }
}
