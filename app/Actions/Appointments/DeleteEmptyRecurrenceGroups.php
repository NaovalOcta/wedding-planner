<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

class DeleteEmptyRecurrenceGroups
{
    /** @param list<int> $groupIds
     * @return Collection<int, RecurrenceGroup>
     */
    public function validate(Wedding $wedding, array $groupIds): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Recurrence cleanup requires an enclosing Wedding transaction.');
        }
        $ids = array_values(array_unique($groupIds));
        sort($ids);
        $groups = RecurrenceGroup::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($groups->count() !== count($ids)) {
            throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
        }
        foreach ($groups as $group) {
            $children = $group->appointments()->orderBy('id')->lockForUpdate()->get();
            if ($group->wedding_id !== $wedding->id || $children->contains(fn (Appointment $child): bool => $child->wedding_id !== $wedding->id || $child->recurrence_sequence === null || $child->recurrence_sequence < 1 || $child->recurrence_sequence > $group->recurrence_count)) {
                throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
            }
            $group->setRelation('appointments', $children);
        }

        return $groups;
    }

    /** @param list<int> $groupIds */
    public function handle(Wedding $wedding, array $groupIds): void
    {
        $groups = $this->validate($wedding, $groupIds);
        foreach ($groups as $group) {
            if (! $group->appointments()->lockForUpdate()->exists() && ! $group->delete()) {
                throw new RuntimeException('Empty recurrence group could not be deleted.');
            }
        }
    }
}
