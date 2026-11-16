<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class WriteRundownItem
{
    public function __construct(private WithEventLock $lock, private EnsureEventMutable $mutable, private ValidateRundownData $validate, private ConfirmEventWarnings $confirm, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, ?RundownItem $item, array $data): RundownItem
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now, User $actor) use ($item, $data): RundownItem {
            assert($current !== null);
            $this->mutable->handle($current, $now);
            Validator::make($data, ['event_id' => ['prohibited'], 'wedding_id' => ['prohibited'], 'status' => ['prohibited'], 'lock_version' => ['prohibited'], 'deleted_at' => ['prohibited']])->validate();
            $children = $current->rundownItems()->orderBy('id')->lockForUpdate()->get();
            $target = $item === null ? new RundownItem : $children->find($item->id);
            if ($target === null) {
                abort(404);
            }
            $target->event()->associate($current);
            $target->fill(Arr::only($data, ['activity_name', 'description']));
            $final = [];
            foreach ($children as $child) {
                if ($child->id !== $target->id) {
                    $final[] = $this->validate->handle(['id' => $child->id, 'activity_name' => $child->activity_name, 'description' => $child->description, 'start_at' => $child->start_at, 'end_at' => $child->end_at], $current);
                }
            }
            $values = $this->validate->handle(['id' => $target->id, 'activity_name' => $target->activity_name, 'description' => $target->description,
                'start_at' => array_key_exists('start_at', $data) ? $data['start_at'] : $target->start_at, 'end_at' => array_key_exists('end_at', $data) ? $data['end_at'] : $target->end_at], $current);
            $target->fill(Arr::only($values, $target->getFillable()));
            $final[] = $values;
            usort($final, fn (array $a, array $b): int => ($a['id'] ?? 0) <=> ($b['id'] ?? 0));
            $this->confirm->handle($actor, $root, $current, $item === null ? 'rundown_create' : 'rundown_update', $final, $data, $now);
            if (! $target->save()) {
                throw new RuntimeException('Rundown persistence was refused.');
            }
            $this->commit->handle($current);

            return $target->refresh();
        });
    }
}
