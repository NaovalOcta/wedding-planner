<?php

namespace App\Actions\Budgets;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class LockBudgetDeletionReferences
{
    /**
     * @param  list<int|string>  $budgetIds
     * @return Collection<int, Budget>
     */
    public function handle(Wedding $wedding, array $budgetIds): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Budget deletion checks require a locked Wedding transaction.');
        }

        $ids = collect($budgetIds)->map(fn (int|string $id): int => (int) $id)->unique()->sort()->values();

        $vendors = WeddingVendor::query()->whereIn('budget_id', $ids)->orderBy('id')->lockForUpdate()->get();
        $budgets = $wedding->budgets()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        if ($budgets->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'budget_ids' => __('The selected Budgets are unavailable. Reload the list.'),
            ]);
        }

        $expenses = Expense::query()->whereIn('budget_id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($vendors->isNotEmpty() || $expenses->isNotEmpty()) {
            throw ValidationException::withMessages([
                'budget_ids' => __('A Budget referenced by any Vendor or Expense cannot be deleted.'),
            ]);
        }

        return $budgets;
    }
}
