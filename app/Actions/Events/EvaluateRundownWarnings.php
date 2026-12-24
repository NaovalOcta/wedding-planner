<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;

class EvaluateRundownWarnings
{
    /** @param list<array<string, mixed>> $items
     * @return list<array{code: string, message: string, fields: list<string>, related_ids: list<int>}>
     */
    public function handle(Event $event, array $items): array
    {
        $overlap = [];
        $outside = [];
        $hasOverlap = false;
        $hasOutside = false;
        foreach ($items as $index => $item) {
            if ($item['start_at'] === null || $item['end_at'] === null) {
                continue;
            }
            if ($event->status === EventStatus::Draft && $event->start_at !== null && $event->end_at !== null
                && ($item['start_at'] < $event->start_at || $item['end_at'] > $event->end_at)) {
                $hasOutside = true;
                if (isset($item['id'])) {
                    $outside[] = (int) $item['id'];
                }
            }
            foreach (array_slice($items, $index + 1) as $other) {
                if ($other['start_at'] !== null && $other['end_at'] !== null && $item['start_at'] < $other['end_at'] && $item['end_at'] > $other['start_at']) {
                    $hasOverlap = true;
                    foreach ([$item, $other] as $related) {
                        if (isset($related['id'])) {
                            $overlap[] = (int) $related['id'];
                        }
                    }
                }
            }
        }
        $warnings = [];
        foreach (['rundown_overlap' => [$hasOverlap, $overlap, __('Rundown activities overlap.')], 'rundown_outside_draft_event' => [$hasOutside, $outside, __('Rundown extends outside the Draft Event.')]] as $code => [$required, $ids, $message]) {
            if ($required) {
                $ids = array_values(array_unique($ids));
                sort($ids);
                $warnings[] = ['code' => $code, 'message' => $message, 'fields' => ['rundown_items'], 'related_ids' => $ids];
            }
        }

        return $warnings;
    }
}
