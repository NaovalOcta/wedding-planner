<?php

namespace App\Actions\BudgetCategories;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteBudgetCategory
{
    public function handle(User $user, BudgetCategory $category): void
    {
        $persisted = BudgetCategory::query()->findOrFail($category->id);
        Gate::forUser($user)->authorize('delete', $persisted);

        DB::transaction(function () use ($user, $persisted): void {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $current = $wedding->budgetCategories()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('delete', $current);
            $vendors = $current->weddingVendors()->orderBy('id')->lockForUpdate()->get();
            if ($vendors->contains(fn (WeddingVendor $vendor): bool => $vendor->wedding_id !== $wedding->id)) {
                throw ValidationException::withMessages(['budget_category' => __('Budget category ownership integrity could not be verified.')]);
            }
            if ($vendors->isNotEmpty()) {
                throw ValidationException::withMessages(['budget_category' => __('A category used by a WeddingVendor cannot be deleted.')]);
            }
            $budgets = $current->budgets()->lockForUpdate()->get();
            if ($budgets->contains(fn (Budget $budget): bool => $budget->wedding_id !== $wedding->id)) {
                throw ValidationException::withMessages(['budget_category' => __('Budget category ownership integrity could not be verified.')]);
            }
            if ($budgets->isNotEmpty()) {
                throw ValidationException::withMessages(['budget_category' => __('A category used by a Budget cannot be deleted.')]);
            }
            $current->delete();
        });
    }
}
