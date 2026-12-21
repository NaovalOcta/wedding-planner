<?php

namespace App\Actions\Budgets;

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GetWeddingBudgetSummary
{
    /** @return array<string, string|int|bool|null> */
    public function handle(User $user, Wedding $wedding): array
    {
        $currentWedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $currentWedding);

        return $this->calculate($this->totalsQuery($currentWedding)->firstOrFail());
    }

    /** @return array{count: int, financials: array<string, string|int|bool|null>, categories: list<array{key: string, name: string, estimate: string}>} */
    public function forDashboard(User $user, Wedding $wedding): array
    {
        $currentWedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('viewAny', [Budget::class, $currentWedding]);

        $totals = $this->totalsQuery($currentWedding)
            ->selectSub(Budget::query()->where('wedding_id', $currentWedding->id)->selectRaw('COUNT(*)'), 'budget_count');
        $ranking = DB::table('budgets as b')
            ->joinSub(BudgetCategory::availableFor($currentWedding)->select('id', 'name'), 'c', 'c.id', '=', 'b.budget_category_id')
            ->where('b.wedding_id', $currentWedding->id)
            ->select('c.id', 'c.name')->selectRaw('SUM(b.estimated_amount) AS estimate')
            ->groupBy('c.id', 'c.name')->orderByDesc('estimate')->orderBy('c.id')->limit(4);
        $rows = DB::query()->fromSub($totals, 'totals')->leftJoinSub($ranking, 'ranking', fn ($join) => $join->on(DB::raw('1'), '=', DB::raw('1')))
            ->select('totals.*', 'ranking.id', 'ranking.name', 'ranking.estimate')
            ->orderByDesc('ranking.estimate')->orderBy('ranking.id')->get();
        $first = $rows->first();
        $categories = [];
        foreach ($rows as $row) {
            if ($row->id !== null) {
                $categories[] = ['key' => (string) $row->id, 'name' => $row->name, 'estimate' => (string) $row->estimate];
            }
        }

        return ['count' => (int) $first->budget_count, 'financials' => $this->calculate($first), 'categories' => $categories];
    }

    private function totalsQuery(Wedding $currentWedding): Builder
    {
        return DB::query()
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

    }

    /** @return array<string, string|int|bool|null> */
    private function calculate(object $totals): array
    {
        return (new CalculateBudgetFinancials)->handle((string) $totals->total_estimated_budget,
            (string) $totals->total_expense, (string) $totals->known_paid_amount,
            (int) $totals->unknown_payment_expenses_count);
    }
}
