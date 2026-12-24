<?php

namespace App\Actions\Appointments;

use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeleteRecurrenceGroup
{
    public function __construct(private DeleteEmptyRecurrenceGroups $groups, private AuthorizeAppointmentWrite $authorizeWrite) {}

    public function handle(User $user, RecurrenceGroup $group): void
    {
        $persisted = RecurrenceGroup::query()->findOrFail($group->id);
        DB::transaction(function () use ($user, $persisted): void {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $this->authorizeWrite->handle($user, $wedding);
            $group = $this->groups->validate($wedding, [$persisted->id])->sole();
            $count = $group->appointments->count();
            if ($group->appointments()->delete() !== $count) {
                throw new RuntimeException('Group occurrences could not be deleted.');
            }
            if (! $group->delete()) {
                throw new RuntimeException('Recurrence group could not be deleted.');
            }
        }, 3);
    }
}
