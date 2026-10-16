<?php

namespace App\Http\Controllers;

use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\DeleteBudget;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Budgets\UpdateBudget;
use App\Http\Requests\Budgets\StoreBudgetRequest;
use App\Http\Requests\Budgets\UpdateBudgetRequest;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
    public function index(Request $request, Wedding $wedding, GetWeddingBudgetSummary $getWeddingBudgetSummary): Response
    {
        Gate::authorize('viewAny', [Budget::class, $wedding]);
        $canManage = $request->user()->can('update', $wedding);
        $budgets = $wedding->budgets()->withExpenseTotals()->with('budgetCategory')->get();

        return Inertia::render('budgets/index', [
            'weddingId' => $wedding->id,
            'budgets' => $budgets->map(fn (Budget $budget): array => $this->budgetData($budget, $canManage)),
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create_budget' => $canManage, 'create_custom_category' => $canManage],
            'summary' => $getWeddingBudgetSummary->handle($request->user(), $wedding),
        ]);
    }

    public function show(Request $request, Wedding $wedding, Budget $budget): Response
    {
        Gate::authorize('view', $budget);
        $canManage = $request->user()->can('update', $wedding);
        $budget = $wedding->budgets()->withExpenseTotals()->with(['budgetCategory', 'expenses'])->findOrFail($budget->id);

        return Inertia::render('budgets/show', [
            'weddingId' => $wedding->id,
            'budget' => $this->budgetData($budget, $canManage),
            'expenses' => $budget->expenses->map(fn (Expense $expense): array => [
                'id' => $expense->id, 'vendor_name' => $expense->vendor_name,
                'amount' => $expense->amount, 'expense_date' => $expense->expense_date->toDateString(),
                'description' => $expense->description, 'notes' => $expense->notes,
                'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ]),
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create_custom_category' => $canManage, 'create_expense' => $canManage],
        ]);
    }

    public function store(StoreBudgetRequest $request, Wedding $wedding, CreateBudget $createBudget): RedirectResponse
    {
        $budget = $createBudget->handle($request->user(), $wedding, $request->validated());

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function update(UpdateBudgetRequest $request, Wedding $wedding, Budget $budget, UpdateBudget $updateBudget): RedirectResponse
    {
        $updateBudget->handle($request->user(), $budget, $request->validated());

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function destroy(Request $request, Wedding $wedding, Budget $budget, DeleteBudget $deleteBudget): RedirectResponse
    {
        Gate::authorize('delete', $budget);
        $deleteBudget->handle($request->user(), $budget);

        return to_route('weddings.budgets.index', $wedding);
    }

    /** @return array<string, mixed> */
    private function budgetData(Budget $budget, bool $canManage): array
    {
        return [
            'id' => $budget->id, 'name' => $budget->name,
            'estimated_amount' => $budget->estimated_amount, 'currency' => $budget->currency,
            'notes' => $budget->notes,
            'budget_category' => ['id' => $budget->budgetCategory->id, 'name' => $budget->budgetCategory->name],
            'expenses_count' => (int) $budget->getAttribute('expenses_count'),
            'total_expense' => (string) ($budget->getAttribute('total_expense') ?? '0'),
            'remaining_budget' => (string) $budget->getAttribute('remaining_budget'),
            'is_over_budget' => str_starts_with((string) $budget->getAttribute('remaining_budget'), '-'),
            'permissions' => ['update' => $canManage, 'delete' => $canManage],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function categoryData(Wedding $wedding, bool $canManage): array
    {
        return array_values(BudgetCategory::availableFor($wedding)
            ->withExists('budgets')
            ->withCount(['budgets' => fn (Builder $query) => $query->where('wedding_id', $wedding->id)])
            ->addSelect(['expenses_count' => Expense::query()->selectRaw('COUNT(*)')
                ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->whereColumn('budgets.budget_category_id', 'budget_categories.id')
                ->where('budgets.wedding_id', $wedding->id)])
            ->get()->map(fn (BudgetCategory $category): array => [
                'id' => $category->id, 'name' => $category->name,
                'is_predefined' => $category->wedding_id === null,
                'budgets_count' => (int) $category->getAttribute('budgets_count'),
                'expenses_count' => (int) $category->getAttribute('expenses_count'),
                'permissions' => [
                    'update' => $canManage && $category->wedding_id !== null,
                    'delete' => $canManage && $category->wedding_id !== null && ! $category->getAttribute('budgets_exists'),
                ],
            ])->all());
    }
}
