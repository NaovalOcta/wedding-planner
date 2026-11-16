<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EvaluateEventWarnings
{
    /** @return Collection<int, Event> */
    public function comparators(Wedding $wedding, Event $event, CarbonImmutable $now): Collection
    {
        return $wedding->events()->where('id', '!=', $event->id ?? 0)->whereNotNull('start_at')->whereColumn('end_at', '>', 'start_at')
            ->where(fn ($query) => $query->where('status', EventStatus::Draft->value)->orWhere(fn ($query) => $query->where('status', EventStatus::Scheduled->value)->where('end_at', '>', $now)))
            ->orderBy('id')->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->get();
    }

    /** @param Collection<int, Event> $comparators
     * @return list<array{code: string, message: string, fields: list<string>, related_ids: list<int>}>
     */
    public function handle(Wedding $wedding, Event $event, Collection $comparators, CarbonImmutable $now): array
    {
        if ($event->start_at === null || $event->end_at === null) {
            return [];
        }
        $warnings = [];
        $overlap = array_values($comparators->filter(fn (Event $peer): bool => $event->start_at < $peer->end_at && $event->end_at > $peer->start_at)->map(fn (Event $peer): int => $peer->id)->all());
        if ($overlap !== []) {
            $warnings[] = ['code' => 'event_overlap', 'message' => __('This Event overlaps another Event.'), 'fields' => ['start_at', 'end_at'], 'related_ids' => $overlap];
        }
        $start = CarbonImmutable::parse($wedding->getRawOriginal('wedding_date'), 'Asia/Jakarta')->startOfDay()->utc();
        $end = CarbonImmutable::parse($wedding->getRawOriginal('wedding_end_date'), 'Asia/Jakarta')->addDay()->startOfDay()->utc();
        if ($event->start_at < $start || $event->end_at > $end) {
            $warnings[] = ['code' => 'outside_wedding_range', 'message' => __('This Event is outside the Wedding date range.'), 'fields' => ['start_at', 'end_at'], 'related_ids' => []];
        }
        if ($event->status === EventStatus::Scheduled && $event->start_at <= $now && $now < $event->end_at) {
            $warnings[] = ['code' => 'event_already_started', 'message' => __('This Event has already started.'), 'fields' => ['start_at'], 'related_ids' => []];
        }

        return $warnings;
    }
}
