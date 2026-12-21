<?php

namespace App\Actions\WeddingVendors;

use App\Models\Appointment;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class BuildWeddingVendorDeletionFingerprints
{
    /**
     * @param  Collection<int, WeddingVendor>  $vendors
     * @return array<string, string>
     */
    public function handle(Wedding $wedding, Collection $vendors): array
    {
        $vendorIds = $vendors->modelKeys();
        if ($vendorIds === []) {
            return [];
        }

        $expenses = Expense::query()->where(fn (Builder $query): Builder => $query
            ->whereIn('wedding_vendor_id', $vendorIds)
            ->orWhereIn('canonical_vendor_id', $vendorIds))
            ->orderBy('id')
            ->get();
        $appointments = Appointment::query()->whereIn('wedding_vendor_id', $vendorIds)->orderBy('id')->get();
        $groupIds = $appointments->pluck('recurrence_group_id')->filter()->unique()->values()->all();
        $groups = RecurrenceGroup::query()->whereKey($groupIds)->orderBy('id')
            ->with(['appointments' => fn (Builder $query): Builder => $query->orderBy('id')])
            ->get();
        $budgetIds = $vendors->pluck('budget_id')->filter()
            ->merge($expenses->pluck('budget_id'))
            ->unique()->sort()->values()->all();
        $budgets = Budget::query()->whereKey($budgetIds)->orderBy('id')->get();

        return $this->fromRows($wedding, $vendors, $budgets, $expenses, $appointments, $groups);
    }

    /**
     * @param  Collection<int, WeddingVendor>  $vendors
     * @param  Collection<int, Budget>  $budgets
     * @param  Collection<int, Expense>  $expenses
     * @param  Collection<int, Appointment>  $appointments
     * @param  Collection<int, RecurrenceGroup>  $groups
     * @return array<string, string>
     */
    public function fromRows(
        Wedding $wedding,
        Collection $vendors,
        Collection $budgets,
        Collection $expenses,
        Collection $appointments,
        Collection $groups,
    ): array {
        if ($vendors->isEmpty()) {
            return [];
        }

        $fingerprints = [];

        foreach ($vendors as $vendor) {
            $vendorId = (int) $vendor->id;
            $vendorExpenses = $expenses->filter(fn (Expense $expense): bool => in_array(
                $vendorId,
                array_filter([(int) $expense->canonical_vendor_id, (int) $expense->wedding_vendor_id]),
                true,
            ))
                ->sortBy('id')->values();
            $vendorAppointments = $appointments->filter(fn (Appointment $appointment): bool => (int) $appointment->wedding_vendor_id === $vendorId)
                ->sortBy('id')->values();
            $vendorGroupIds = $vendorAppointments->pluck('recurrence_group_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
            $vendorGroups = $groups->filter(fn (RecurrenceGroup $group): bool => in_array((int) $group->id, $vendorGroupIds, true))
                ->sortBy('id')->values();
            $groupAppointments = $vendorGroups->flatMap(fn (RecurrenceGroup $group): Collection => $group->appointments)
                ->unique('id')->sortBy('id')->values();
            $relatedAppointments = $vendorAppointments->merge($groupAppointments)->unique('id')->sortBy('id')->values();
            $relatedBudgetIds = $vendorExpenses->pluck('budget_id')
                ->merge([$vendor->budget_id])
                ->filter()
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
            $relatedBudgets = $budgets->filter(fn (Budget $budget): bool => in_array((int) $budget->id, $relatedBudgetIds, true))
                ->sortBy('id')->values();

            $state = [
                'cycle' => (string) $wedding->getRawOriginal('planning_cycle_version'),
                'vendor' => $this->attributes($vendor),
                'budgets' => $relatedBudgets->map(fn (Budget $budget): array => $this->attributes($budget))->all(),
                'expenses' => $vendorExpenses->map(fn (Expense $expense): array => $this->attributes($expense))->all(),
                'appointments' => $relatedAppointments->map(fn (Appointment $appointment): array => $this->attributes($appointment))->all(),
                'recurrence_groups' => $vendorGroups->map(fn (RecurrenceGroup $group): array => [
                    'group' => $this->attributes($group),
                    'appointments' => $group->appointments
                        ->sortBy('id')
                        ->map(fn (Appointment $appointment): array => $this->attributes($appointment))
                        ->values()
                        ->all(),
                ])->all(),
            ];

            $fingerprints[(string) $vendorId] = hash('sha256', serialize($state));
        }

        return $fingerprints;
    }

    /** @return array<string, mixed> */
    private function attributes(Model $model): array
    {
        $attributes = $model->getAttributes();
        ksort($attributes);

        return $attributes;
    }
}
