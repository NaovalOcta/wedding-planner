<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\RundownItem;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class DeleteRundownItem
{
    public function __construct(private WithEventLock $lock, private EnsureEventMutable $mutable, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, RundownItem $item, array $data): void
    {
        $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now) use ($item, $data): void {
            assert($current !== null);
            $this->mutable->handle($current, $now);
            Validator::make($data, ['confirmed' => ['required', 'accepted']])->validate();
            $target = $current->rundownItems()->lockForUpdate()->findOrFail($item->id);
            if (! $target->delete()) {
                throw new RuntimeException('Rundown deletion was refused.');
            }
            $this->commit->handle($current);
        });
    }
}
