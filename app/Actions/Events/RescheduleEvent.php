<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RescheduleEvent
{
    public function __construct(private WithEventLock $lock, private EnsureEventMutable $mutable, private ValidateEventData $validate, private ValidateRundownData $rundown, private ConfirmEventWarnings $confirm, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): Event
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now, User $actor) use ($data): Event {
            assert($current !== null);
            $this->mutable->handle($current, $now);
            Validator::make($data, ['title' => ['prohibited'], 'location' => ['prohibited'], 'description' => ['prohibited'], 'intent' => ['prohibited'], 'rundown_items' => ['sometimes', 'array'],
                'rundown_items.*' => ['array:id,start_at,end_at'], 'rundown_items.*.id' => ['required', 'integer', 'distinct'], 'rundown_items.*.start_at' => ['present', 'nullable'], 'rundown_items.*.end_at' => ['present', 'nullable']])->validate();
            $current->fill($this->validate->handle($data, $current, $current->status === EventStatus::Scheduled, $now));
            $children = $current->rundownItems()->orderBy('id')->lockForUpdate()->get();
            $submitted = [];
            foreach ($data['rundown_items'] ?? [] as $index => $times) {
                if (! $children->contains('id', $times['id'])) {
                    throw ValidationException::withMessages(['rundown_items.'.$index.'.id' => __('The current Event child set changed or contains an invalid activity.')]);
                }
                $submitted[(int) $times['id']] = [$times, $index];
            }
            $final = [];
            foreach ($children as $child) {
                [$times, $index] = $submitted[$child->id] ?? [[], $child->id];
                $values = $this->rundown->handle(['id' => $child->id, 'activity_name' => $child->activity_name, 'description' => $child->description,
                    'start_at' => array_key_exists('start_at', $times) ? $times['start_at'] : $child->start_at,
                    'end_at' => array_key_exists('end_at', $times) ? $times['end_at'] : $child->end_at], $current, 'rundown_items.'.$index.'.');
                $final[] = $values;
                if (isset($submitted[$child->id])) {
                    $child->fill(Arr::only($values, ['start_at', 'end_at']));
                }
            }
            $this->confirm->handle($actor, $root, $current, 'reschedule', $final, $data, $now);
            foreach ($children as $child) {
                if (isset($submitted[$child->id]) && ! $child->save()) {
                    throw new RuntimeException('Coordinated Rundown persistence was refused.');
                }
            }

            return $this->commit->handle($current);
        });
    }
}
