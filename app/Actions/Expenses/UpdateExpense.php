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

class UpdateExpense
{
    use ExpenseValidationRules;

    public function __construct(private ResolveWeddingVendor $resolveWeddingVendor) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Expense $expense, array $data): Expense
    {
        $persisted = Expense::query()->findOrFail($expense->id);
        $persistedBudget = Budget::query()->findOrFail($persisted->budget_id);

        return DB::transaction(function () use ($user, $persisted, $persistedBudget, $data): Expense {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);
            $budget = $wedding->budgets()->lockForUpdate()->findOrFail($persistedBudget->id);
            $expense = $budget->expenses()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('update', $expense);
            $data = Validator::make($this->normalizeExpenseInput($data), $this->expenseRules($wedding, true, $expense, $data))->validate();
            $this->validatePaymentPair($data, $expense);
            Validator::make($this->normalizeExpenseInput(['description' => $data['description'] ?? $expense->description]),
                ['description' => ['required', 'string']])->validate();
            if ($expense->wedding_vendor_id !== null) {
                $this->resolveWeddingVendor->handle($user, $wedding, $expense->wedding_vendor_id);
            }
            if (array_key_exists('wedding_vendor_id', $data)) {
                $vendor = $data['wedding_vendor_id'] !== null ? $this->resolveWeddingVendor->handle($user, $wedding, (int) $data['wedding_vendor_id']) : null;
                if ($vendor !== null && $expense->wedding_vendor_id !== $vendor->id) {
                    $expense->vendor_name = $vendor->vendor_name;
                }
                $expense->weddingVendor()->associate($vendor);
            }
            $expense->fill(Arr::only($data, ['vendor_name', 'amount', 'paid_amount', 'expense_date', 'description', 'notes']));
            if (! $expense->save()) {
                throw new RuntimeException('Expense could not be saved.');
            }

            return $expense;
        });
    }
}
