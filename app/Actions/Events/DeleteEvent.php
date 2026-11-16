<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteEvent
{
    public function __construct(private WithEventLock $lock, private CommitEventAggregate $commit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, Event $event, array $data): string
    {
        return $this->lock->handle($user, $wedding, $event, $data, function (Wedding $root, ?Event $current, CarbonImmutable $now) use ($data): string {
            assert($current !== null);
            Validator::make($data, ['confirmed' => ['required', 'accepted']])->validate();
            $references = DB::table('information_schema.KEY_COLUMN_USAGE')->selectRaw('TABLE_NAME AS table_name, COLUMN_NAME AS column_name')
                ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('REFERENCED_TABLE_NAME', 'events')->get();
            foreach ($references as $reference) {
                if (! in_array([$reference->table_name, $reference->column_name], [['tasks', 'event_id'], ['rundown_items', 'event_id'], ['event_guest', 'event_id']], true)) {
                    throw ValidationException::withMessages(['dependency' => __('Event dependencies require an integrity review before deletion.')]);
                }
            }
            $children = $current->rundownItems()->orderBy('id')->lockForUpdate()->get();
            $tasks = DB::table('tasks')->where('event_id', $current->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $pivots = DB::table('event_guest')->where('event_id', $current->id)->orderBy('guest_id')->lockForUpdate()->get();
            if ($tasks->isNotEmpty() || $pivots->isNotEmpty()) {
                throw ValidationException::withMessages(['dependency' => __('This Event is still referenced and cannot be deleted safely.')]);
            }
            if ($children->isEmpty()) {
                if (! $current->forceDelete()) {
                    throw new RuntimeException('Event hard deletion was refused.');
                }

                return 'hard_deleted';
            }
            $this->commit->handle($current);
            if (! $current->delete()) {
                throw new RuntimeException('Event soft deletion was refused.');
            }

            return 'soft_deleted';
        });
    }
}
