<?php

namespace App\Actions\Expenses;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteExpense
{
    public function handle(User $user, Expense $expense): void
    {
        DB::transaction(function () use ($user, $expense): void {
            $persisted = Expense::query()->findOrFail($expense->id);
            $budget = Budget::query()->findOrFail($persisted->budget_id);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($budget->wedding_id);
            $currentBudget = $wedding->budgets()->lockForUpdate()->findOrFail($budget->id);
            $currentExpense = $currentBudget->expenses()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('delete', $currentExpense);
            $currentExpense->delete();
        });
    }
}
