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

class CreateExpense
{
    use ExpenseValidationRules;

    /** @param array<string, mixed> $data */
    public function handle(User $user, Budget $budget, array $data): Expense
    {
        return DB::transaction(function () use ($user, $budget, $data): Expense {
            $persistedBudget = Budget::query()->findOrFail($budget->id);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            $currentBudget = $wedding->budgets()->lockForUpdate()->findOrFail($persistedBudget->id);
            Gate::forUser($user)->authorize('create', [Expense::class, $currentBudget]);
            $currentExpense = new Expense;
            $currentExpense->budget()->associate($currentBudget);
            $currentExpense->payment_status = null;
            $data = Validator::make($this->trimFinancialStrings($data, ['vendor_name']), $this->expenseRules(false))->validate();
            $currentExpense->fill(Arr::only($data, ['vendor_name', 'amount', 'expense_date', 'description', 'notes']));
            $currentExpense->save();

            return $currentExpense;
        });
    }
}
