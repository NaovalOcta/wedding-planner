<?php

namespace App\Http\Controllers;

use App\Actions\Budgets\CalculateBudgetFinancials;
use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\DeleteBudget;
use App\Actions\Budgets\DeleteBudgets;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Budgets\UpdateBudget;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\Budgets\BulkDeleteBudgetsRequest;
use App\Http\Requests\Budgets\DeleteBudgetRequest;
use App\Http\Requests\Budgets\StoreBudgetRequest;
use App\Http\Requests\Budgets\UpdateBudgetRequest;
use App\Http\Requests\WeddingVendors\VendorSelectorRequest;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
    use LocksWeddingCycle;

    public function index(Request $request, Wedding $wedding, GetWeddingBudgetSummary $getWeddingBudgetSummary): Response
    {
        Gate::authorize('viewAny', [Budget::class, $wedding]);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        $canManage = $request->user()->can('update', $wedding);
        $budgets = $wedding->budgets()->withExpenseTotals()->with('budgetCategory')->get();

        return Inertia::render('project/budget/budget-manage', [
            'weddingId' => (string) $wedding->id,
            'activeBudgetId' => null, 'budget' => null, 'expenses' => [],
            'budgets' => $budgets->map(fn (Budget $budget): array => $this->budgetData($budget, $canManage)),
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create_budget' => $canManage, 'create_custom_category' => $canManage],
            'summary' => $getWeddingBudgetSummary->handle($request->user(), $wedding),
        ]);
    }

    public function show(VendorSelectorRequest $request, Wedding $wedding, Budget $budget, ListWeddingVendors $listVendors, GetWeddingBudgetSummary $getWeddingBudgetSummary): Response|JsonResponse
    {
        Gate::authorize('view', $budget);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        request()->attributes->set(ResolveNavigationContext::class, $wedding);
        $canManage = $request->user()->can('update', $wedding);
        $budget = $wedding->budgets()->withExpenseTotals()->with(['budgetCategory', 'expenses'])->findOrFail($budget->id);

        $expenses = $budget->expenses->map(fn (Expense $expense): array => [
            'id' => (string) $expense->id, 'vendor_name' => $expense->vendor_name,
            'wedding_vendor_id' => $expense->wedding_vendor_id === null ? null : (string) $expense->wedding_vendor_id,
            'amount' => $expense->amount, 'paid_amount' => $expense->paid_amount,
            'expense_date' => $expense->expense_date->toDateString(),
            'description' => $expense->description, 'notes' => $expense->notes,
            'permissions' => ['update' => $canManage, 'delete' => $canManage],
        ]);
        if (! $request->header('X-Inertia') && $request->wantsJson()) {
            return response()->json([
                'weddingId' => (string) $wedding->id, 'budget' => $this->budgetData($budget, $canManage),
                'expenses' => $expenses, 'permissions' => ['create_expense' => $canManage],
            ])->header('Cache-Control', 'private, no-store')->setVary(['Accept', 'X-Inertia'], false);
        }

        return Inertia::render('project/budget/budget-manage', [
            'weddingId' => (string) $wedding->id,
            'activeBudgetId' => (string) $budget->id,
            'budgets' => $wedding->budgets()->withExpenseTotals()->with('budgetCategory')->get()
                ->map(fn (Budget $item): array => $this->budgetData($item, $canManage)),
            'summary' => $getWeddingBudgetSummary->handle($request->user(), $wedding),
            'budget' => $this->budgetData($budget, $canManage),
            'vendorSelector' => Inertia::optional(function () use ($listVendors, $request, $wedding): array {
                $vendors = $listVendors->selector($request->user(), $wedding, $request->validated());

                return ['data' => $vendors->getCollection()->map(fn (WeddingVendor $vendor): array => [
                    'id' => (string) $vendor->id, 'vendor_name' => $vendor->vendor_name,
                    'budget_category' => ['id' => (string) $vendor->budgetCategory->id, 'name' => $vendor->budgetCategory->name],
                    'booking_status' => $vendor->booking_status->value, 'priority' => $vendor->priority->value,
                ])->values()->all(), 'links' => $vendors->linkCollection()->all(),
                    'meta' => ['current_page' => $vendors->currentPage(), 'last_page' => $vendors->lastPage(),
                        'per_page' => $vendors->perPage(), 'total' => $vendors->total(), 'from' => $vendors->firstItem(), 'to' => $vendors->lastItem()]];
            }),
            'expenses' => $expenses,
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create_budget' => $canManage, 'create_custom_category' => $canManage, 'create_expense' => $canManage],
        ]);
    }

    public function store(StoreBudgetRequest $request, Wedding $wedding, CreateBudget $createBudget): RedirectResponse
    {
        $budget = $this->writer($request, $wedding, fn (Wedding $locked) => $createBudget->handle($request->user(), $locked, $request->validated()));

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function update(UpdateBudgetRequest $request, Wedding $wedding, Budget $budget, UpdateBudget $updateBudget): RedirectResponse
    {
        $this->writer($request, $wedding, fn (Wedding $locked) => $updateBudget->handle($request->user(), $budget, $request->validated()));

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function destroy(DeleteBudgetRequest $request, Wedding $wedding, Budget $budget, DeleteBudget $deleteBudget): RedirectResponse
    {
        Gate::authorize('delete', $budget);
        $this->writer($request, $wedding, fn () => $deleteBudget->handle($request->user(), $budget));

        return to_route('weddings.budgets.index', $wedding);
    }

    public function bulkDestroy(BulkDeleteBudgetsRequest $request, Wedding $wedding, DeleteBudgets $deleteBudgets): RedirectResponse
    {
        $this->writer($request, $wedding, fn (Wedding $locked) => $deleteBudgets->handle($request->user(), $locked, $request->validated('budget_ids')));

        return to_route('weddings.budgets.index', $wedding);
    }

    /** @return array<string, mixed> */
    private function budgetData(Budget $budget, bool $canManage): array
    {
        return [
            'id' => (string) $budget->id, 'name' => $budget->name,
            'estimated_amount' => $budget->estimated_amount, 'currency' => $budget->currency,
            'notes' => $budget->notes,
            'budget_category' => ['id' => (string) $budget->budgetCategory->id, 'name' => $budget->budgetCategory->name],
            'expenses_count' => (int) $budget->getAttribute('expenses_count'),
            'total_expense' => (string) ($budget->getAttribute('total_expense') ?? '0'),
            'remaining_budget' => (string) $budget->getAttribute('remaining_budget'),
            'is_over_budget' => str_starts_with((string) $budget->getAttribute('remaining_budget'), '-'),
            'permissions' => ['update' => $canManage, 'delete' => $canManage],
            ...(new CalculateBudgetFinancials)->handle($budget->estimated_amount,
                (string) ($budget->getAttribute('total_expense') ?? '0'),
                (string) ($budget->getAttribute('known_paid_amount') ?? '0'),
                (int) $budget->getAttribute('unknown_payment_expenses_count')),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function categoryData(Wedding $wedding, bool $canManage): array
    {
        return array_values(BudgetCategory::availableFor($wedding)
            ->withExists(['budgets', 'weddingVendors'])
            ->withCount(['budgets' => fn (Builder $query) => $query->where('wedding_id', $wedding->id)])
            ->addSelect(['expenses_count' => Expense::query()->selectRaw('COUNT(*)')
                ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
                ->whereColumn('budgets.budget_category_id', 'budget_categories.id')
                ->where('budgets.wedding_id', $wedding->id)])
            ->orderByRaw('wedding_id IS NOT NULL')->orderBy('name')->orderBy('id')
            ->get()->map(fn (BudgetCategory $category): array => [
                'id' => (string) $category->id, 'name' => $category->name,
                'is_predefined' => $category->wedding_id === null,
                'budgets_count' => (int) $category->getAttribute('budgets_count'),
                'expenses_count' => (int) $category->getAttribute('expenses_count'),
                'permissions' => [
                    'update' => $canManage && $category->wedding_id !== null,
                    'delete' => $canManage && $category->wedding_id !== null && ! $category->getAttribute('budgets_exists') && ! $category->getAttribute('wedding_vendors_exists'),
                ],
            ])->all());
    }
}
