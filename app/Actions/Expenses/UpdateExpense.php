<?php

namespace App\Actions\Expenses;

use App\Concerns\ExpenseValidationRules;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class UpdateExpense
{
    use ExpenseValidationRules;

    /** @param array<string, mixed> $data */
    public function handle(User $user, Expense $expense, array $data): Expense
    {
        return DB::transaction(function () use ($user, $expense, $data): Expense {
            $persistedExpense = Expense::query()->findOrFail($expense->id);
            $persistedBudget = Budget::query()->findOrFail($persistedExpense->budget_id);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            $currentBudget = $wedding->budgets()->lockForUpdate()->findOrFail($persistedBudget->id);
            $currentExpense = $currentBudget->expenses()->lockForUpdate()->findOrFail($persistedExpense->id);
            Gate::forUser($user)->authorize('update', $currentExpense);
            $data = Validator::make($this->trimFinancialStrings($data, ['vendor_name']), $this->expenseRules(true))->validate();
            $currentExpense->fill(Arr::only($data, ['vendor_name', 'amount', 'expense_date', 'description', 'notes']));
            $currentExpense->save();

            return $currentExpense;
        });
    }
}
