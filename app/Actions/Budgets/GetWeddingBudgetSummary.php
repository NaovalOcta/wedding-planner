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
    /** @return array<string, string|int|bool|null> */
    public function handle(User $user, Wedding $wedding): array
    {
        $currentWedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $currentWedding);
        $aggregates = DB::query()
            ->selectSub(Budget::query()->where('wedding_id', $currentWedding->id)
                ->selectRaw('COALESCE(SUM(estimated_amount), 0)'), 'total_estimated_budget')
            ->selectSub(Expense::query()->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->where('budgets.wedding_id', $currentWedding->id)
                ->selectRaw('COALESCE(SUM(expenses.amount), 0)'), 'total_expense')
            ->selectSub(Expense::query()->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->where('budgets.wedding_id', $currentWedding->id)
                ->selectRaw('COALESCE(SUM(expenses.paid_amount), 0)'), 'known_paid_amount')
            ->selectSub(Expense::query()->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->where('budgets.wedding_id', $currentWedding->id)->whereNull('expenses.paid_amount')
                ->selectRaw('COUNT(*)'), 'unknown_payment_expenses_count');

        $totals = $aggregates->firstOrFail();

        return (new CalculateBudgetFinancials)->handle((string) $totals->total_estimated_budget,
            (string) $totals->total_expense, (string) $totals->known_paid_amount,
            (int) $totals->unknown_payment_expenses_count);
    }
}
