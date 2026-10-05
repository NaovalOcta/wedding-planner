<?php

namespace App\Actions\Budgets;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GetWeddingBudgetSummary
{
    /** @return array{total_estimated_budget: string, total_expense: string, remaining_budget: string, is_over_budget: bool, currency: string} */
    public function handle(User $user, Wedding $wedding): array
    {
        $currentWedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $currentWedding);
        $aggregates = DB::query()
            ->selectSub(Budget::query()->where('wedding_id', $currentWedding->id)
                ->selectRaw('COALESCE(SUM(estimated_amount), 0)'), 'total_estimated_budget')
            ->selectSub(Expense::query()->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->where('budgets.wedding_id', $currentWedding->id)
                ->selectRaw('COALESCE(SUM(expenses.amount), 0)'), 'total_expense');

        $totals = DB::query()->fromSub($aggregates, 'budget_totals')
            ->selectRaw('total_estimated_budget, total_expense, total_estimated_budget - total_expense AS remaining_budget, total_expense > total_estimated_budget AS is_over_budget')
            ->firstOrFail();

        return [
            'total_estimated_budget' => (string) $totals->total_estimated_budget,
            'total_expense' => (string) $totals->total_expense,
            'remaining_budget' => (string) $totals->remaining_budget,
            'is_over_budget' => (bool) $totals->is_over_budget,
            'currency' => 'idr',
        ];
    }
}
