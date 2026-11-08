<?php

namespace App\Actions\WeddingVendors;

use App\Actions\Appointments\DeleteEmptyRecurrenceGroups;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

class DeleteLockedWeddingVendors
{
    public function __construct(private DeleteEmptyRecurrenceGroups $groups) {}

    /** @param Collection<int, WeddingVendor> $vendors */
    public function handle(Wedding $wedding, Collection $vendors): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Vendor deletion requires an enclosing Wedding transaction.');
        }
        if ($vendors->isEmpty() || $vendors->contains(fn (WeddingVendor $vendor): bool => $vendor->wedding_id !== $wedding->id)) {
            $this->invalid();
        }
        $ids = $vendors->modelKeys();
        $categoryIds = $vendors->pluck('budget_category_id')->unique()->all();
        $expenseQuery = Expense::query()->whereIn('wedding_vendor_id', $ids);
        $appointmentQuery = Appointment::query()->whereIn('wedding_vendor_id', $ids);
        $groupIds = (clone $appointmentQuery)->whereNotNull('recurrence_group_id')->pluck('recurrence_group_id')->unique()->all();

        // Reject foreign aggregates before acquiring dependency locks. The Wedding lock serializes valid association writers.
        if (BudgetCategory::availableFor($wedding)->whereKey($categoryIds)->count() !== count($categoryIds)) {
            throw ValidationException::withMessages(['vendor' => __('Vendor ownership integrity could not be verified.')]);
        }
        if ((clone $expenseQuery)->whereDoesntHave('budget', fn (Builder $query): Builder => $query->where('wedding_id', $wedding->id))->exists()
            || (clone $appointmentQuery)->where('wedding_id', '!=', $wedding->id)->exists()) {
            $this->invalid();
        }
        if (RecurrenceGroup::query()->whereKey($groupIds)->where('wedding_id', $wedding->id)->count() !== count($groupIds)
            || Appointment::query()->whereIn('recurrence_group_id', $groupIds)->where('wedding_id', '!=', $wedding->id)->exists()) {
            throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
        }
        $categories = BudgetCategory::availableFor($wedding)->whereKey($categoryIds)->orderBy('id')->lockForUpdate()->get();
        $expenses = (clone $expenseQuery)->orderBy('id')->lockForUpdate()->get();
        $budgets = Budget::query()->whereKey($expenses->pluck('budget_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $appointments = (clone $appointmentQuery)->orderBy('id')->lockForUpdate()->get();
        $lockedGroupIds = $appointments->pluck('recurrence_group_id')->filter(fn (mixed $id): bool => $id !== null)->unique()->all();
        if ($categories->count() !== count($categoryIds)
            || $expenses->contains(fn (Expense $expense): bool => $budgets->get($expense->budget_id)?->wedding_id !== $wedding->id
                || $expense->vendor_name === null || preg_match('/[^\s\p{Z}]/u', $expense->vendor_name) !== 1)
            || $appointments->contains(fn (Appointment $appointment): bool => $appointment->wedding_id !== $wedding->id)) {
            $this->invalid();
        }
        $this->groups->validate($wedding, $lockedGroupIds);
        if ($appointments->contains(fn (Appointment $appointment): bool => ($appointment->recurrence_group_id === null) !== ($appointment->recurrence_sequence === null))) {
            throw ValidationException::withMessages(['vendor' => __('Appointment grouping integrity could not be verified.')]);
        }
        if ($expenses->isNotEmpty() && Expense::query()->whereKey($expenses->modelKeys())->whereIn('wedding_vendor_id', $ids)->update(['wedding_vendor_id' => null]) !== $expenses->count()) {
            throw new RuntimeException('Expense references could not be detached.');
        }
        if ($appointments->isNotEmpty() && Appointment::query()->whereKey($appointments->modelKeys())->whereIn('wedding_vendor_id', $ids)->delete() !== $appointments->count()) {
            throw new RuntimeException('Appointments could not be deleted.');
        }
        $this->groups->handle($wedding, $lockedGroupIds);
        foreach ($vendors as $vendor) {
            if (! $vendor->delete()) {
                throw new RuntimeException('Vendor could not be deleted.');
            }
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['vendor' => __('Vendor dependency ownership integrity could not be verified.')]);
    }
}
