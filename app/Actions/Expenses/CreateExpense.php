<?php

namespace App\Actions\Expenses;

use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Concerns\ExpenseValidationRules;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class CreateExpense
{
    use ExpenseValidationRules;

    public function __construct(private ResolveWeddingVendor $resolveWeddingVendor) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Budget $budget, array $data): Expense
    {
        $persistedBudget = Budget::query()->findOrFail($budget->id);

        return DB::transaction(function () use ($user, $persistedBudget, $data): Expense {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);
            $data = Validator::make($this->normalizeExpenseInput($data), $this->expenseRules($wedding, data: $data))->validate();
            $this->validatePaymentPair($data);
            $vendor = isset($data['wedding_vendor_id']) ? $this->resolveWeddingVendor->handle($user, $wedding, (int) $data['wedding_vendor_id']) : null;
            $budget = $wedding->budgets()->lockForUpdate()->findOrFail($persistedBudget->id);
            Gate::forUser($user)->authorize('create', [Expense::class, $budget]);
            $expense = new Expense;
            $expense->budget()->associate($budget);
            $expense->payment_status = null;
            $expense->fill(Arr::only($data, ['vendor_name', 'amount', 'paid_amount', 'expense_date', 'description', 'notes']));
            $expense->weddingVendor()->associate($vendor);
            if ($vendor !== null) {
                $expense->vendor_name = $vendor->vendor_name;
            }
            if (! $expense->save()) {
                throw new RuntimeException('Expense could not be saved.');
            }

            return $expense;
        });
    }
}
