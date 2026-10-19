<?php

namespace App\Actions\WeddingVendors;

use App\Actions\Appointments\DeleteEmptyRecurrenceGroups;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DeleteWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(private DeleteEmptyRecurrenceGroups $groups) {}

    /** @param array<string, mixed> $confirmation */
    public function handle(User $user, WeddingVendor $vendor, array $confirmation): void
    {
        $persisted = WeddingVendor::query()->findOrFail($vendor->id);
        try {
            DB::transaction(function () use ($user, $persisted, $confirmation): void {
                $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
                Gate::forUser($user)->authorize('update', $wedding);
                Validator::make($confirmation, $this->vendorDeletionRules())->validate();
                $vendor = $wedding->weddingVendors()->lockForUpdate()->findOrFail($persisted->id);
                if (! BudgetCategory::availableFor($wedding)->whereKey($vendor->budget_category_id)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['vendor' => __('Vendor ownership integrity could not be verified.')]);
                }
                $expenses = $vendor->expenses()->orderBy('id')->lockForUpdate()->get();
                $budgets = Budget::query()->whereIn('id', $expenses->pluck('budget_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $appointments = $vendor->appointments()->orderBy('id')->lockForUpdate()->get();
                if ($expenses->contains(fn (Expense $expense): bool => $budgets->get($expense->budget_id)?->wedding_id !== $wedding->id
                        || $expense->vendor_name === null || preg_match('/[^\s\p{Z}]/u', $expense->vendor_name) !== 1)
                    || $appointments->contains(fn (Appointment $appointment): bool => $appointment->wedding_id !== $wedding->id)) {
                    throw ValidationException::withMessages(['vendor' => __('Vendor dependency ownership integrity could not be verified.')]);
                }
                $groupIds = [];
                foreach ($appointments as $appointment) {
                    if ($appointment->recurrence_group_id !== null) {
                        $groupIds[] = $appointment->recurrence_group_id;
                    }
                }
                $groupIds = array_values(array_unique($groupIds));
                $this->groups->validate($wedding, $groupIds);
                if ($appointments->contains(fn (Appointment $appointment): bool => ($appointment->recurrence_group_id === null) !== ($appointment->recurrence_sequence === null))) {
                    throw ValidationException::withMessages(['vendor' => __('Appointment grouping integrity could not be verified.')]);
                }
                if ($expenses->isNotEmpty() && $vendor->expenses()->whereKey($expenses->modelKeys())->update(['wedding_vendor_id' => null]) !== $expenses->count()) {
                    throw new RuntimeException('Expense references could not be detached.');
                }
                if ($appointments->isNotEmpty() && $vendor->appointments()->whereKey($appointments->modelKeys())->delete() !== $appointments->count()) {
                    throw new RuntimeException('Appointments could not be deleted.');
                }
                $this->groups->handle($wedding, $groupIds);
                if (! $vendor->delete()) {
                    throw new RuntimeException('Vendor could not be deleted.');
                }
            }, 3);
        } catch (AuthorizationException|ModelNotFoundException|ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Vendor deletion failed and was rolled back.'));
            throw ValidationException::withMessages(['vendor' => __('Vendor deletion could not be completed safely. No changes were saved.')]);
        }
    }
}
