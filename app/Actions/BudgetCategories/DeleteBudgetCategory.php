<?php

namespace App\Actions\BudgetCategories;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteBudgetCategory
{
    public function handle(User $user, BudgetCategory $category): void
    {
        DB::transaction(function () use ($user, $category): void {
            $persisted = BudgetCategory::query()->findOrFail($category->id);
            Gate::forUser($user)->authorize('delete', $persisted);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $current = $wedding->budgetCategories()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('delete', $current);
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
