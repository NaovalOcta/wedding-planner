<?php

namespace App\Http\Controllers;

use App\Actions\Budgets\CalculateBudgetFinancials;
use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\DeleteBudget;
use App\Actions\Budgets\DeleteBudgets;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Budgets\UpdateBudget;
use App\Actions\Expenses\HasPotentialExpenseDuplicate;
use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\WeddingVendors\BuildVendorObligationFingerprint;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Concerns\LocksWeddingCycle;
use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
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
use Brick\Math\BigDecimal;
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

    public function show(
        VendorSelectorRequest $request,
        Wedding $wedding,
        Budget $budget,
        ListWeddingVendors $listVendors,
        GetWeddingBudgetSummary $getWeddingBudgetSummary,
        HasPotentialExpenseDuplicate $hasPotentialExpenseDuplicate,
        BuildVendorObligationFingerprint $obligationFingerprints,
    ): Response|JsonResponse {
        Gate::authorize('view', $budget);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        request()->attributes->set(ResolveNavigationContext::class, $wedding);
        $canManage = $request->user()->can('update', $wedding);
        $filters = $request->validated();
        if (! $request->header('X-Inertia') && $request->wantsJson() && array_key_exists('expense_duplicate_name', $filters)) {
            Gate::authorize('update', $wedding);
            $vendorId = (new ParseChecklistTaskIdentifier)->handle($filters['expense_duplicate_vendor_id']);
            $excludeExpenseId = isset($filters['expense_duplicate_exclude_id'])
                ? (new ParseChecklistTaskIdentifier)->handle($filters['expense_duplicate_exclude_id'])
                : null;

            return response()->json([
                'duplicate' => $hasPotentialExpenseDuplicate->handle(
                    $wedding,
                    $vendorId,
                    $filters['expense_duplicate_name'],
                    $excludeExpenseId,
                ),
            ])->header('Cache-Control', 'private, no-store')->setVary(['Accept', 'X-Inertia'], false);
        }
        $budget = $wedding->budgets()->withExpenseTotals()
            ->with([
                'budgetCategory',
                'expenses.weddingVendor.budgetCategory',
                'expenses.canonicalVendor.budgetCategory',
            ])
            ->findOrFail($budget->id);

        $expenses = $budget->expenses->map(fn (Expense $expense): array => $this->expenseData(
            $expense,
            $canManage,
            $wedding,
            $request->user()->id,
            $obligationFingerprints,
        ));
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

    /** @return array<string, mixed> */
    private function expenseData(
        Expense $expense,
        bool $canManage,
        Wedding $wedding,
        int $actorId,
        BuildVendorObligationFingerprint $obligationFingerprint,
    ): array {
        $weddingId = (int) $wedding->id;
        $source = $expense->getRawOriginal('source');
        $linkedVendor = $expense->weddingVendor;
        $linkedVendorCategory = $linkedVendor?->budgetCategory;
        if ($source === ExpenseSource::Manual->value && $expense->canonical_vendor_id !== null) {
            abort(404);
        }
        if ($source === ExpenseSource::Manual->value
            && $expense->wedding_vendor_id !== null
            && ($linkedVendor === null
                || $linkedVendorCategory === null
                || $linkedVendor->wedding_id !== $weddingId
                || ($linkedVendorCategory->wedding_id !== null && $linkedVendorCategory->wedding_id !== $weddingId))) {
            abort(404);
        }
        if ($source === ExpenseSource::HistoricalVendorAgreement->value
            && ($expense->canonical_vendor_id !== null || $expense->wedding_vendor_id !== null)) {
            abort(404);
        }
        if ($source === ExpenseSource::VendorAgreement->value) {
            $vendor = $expense->canonicalVendor;
            $vendorCategory = $vendor?->budgetCategory;
            if ($vendor === null
                || $vendorCategory === null
                || $vendor->wedding_id !== $weddingId
                || ($vendorCategory->wedding_id !== null && $vendorCategory->wedding_id !== $weddingId)
                || $vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled
                || $vendor->budget_id !== $expense->budget_id
                || $vendor->agreed_price === null
                || ! BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0')
                || $expense->wedding_vendor_id !== $vendor->id
                || ! BigDecimal::of((string) $vendor->agreed_price)->isEqualTo((string) $expense->amount)
                || $expense->payment_history_protected === null) {
                abort(404);
            }
        }
        $mode = match ($source) {
            ExpenseSource::Manual->value => $expense->wedding_vendor_id === null ? 'manual_unlinked' : 'manual_linked',
            ExpenseSource::VendorAgreement->value => (
                ($expense->canonicalVendor ?? $expense->weddingVendor)?->booking_status
                    === WeddingVendorBookingStatus::Cancelled
            ) ? 'auto_cancelled' : 'auto_active',
            ExpenseSource::HistoricalVendorAgreement->value => 'historical',
            default => abort(404),
        };
        $isManual = str_starts_with($mode, 'manual_');
        $vendor = $expense->canonicalVendor ?? $expense->weddingVendor;
        $canDelete = $canManage
            && $isManual
            && $expense->paid_amount !== null
            && BigDecimal::of((string) $expense->paid_amount)->isZero()
            && $expense->payment_history_protected === false;
        $obligationEligible = $canManage
            && $source === ExpenseSource::HistoricalVendorAgreement->value
            && $expense->paid_amount !== null
            && BigDecimal::of((string) $expense->paid_amount)->isZero()
            && $expense->payment_history_protected === false;

        return [
            'id' => (string) $expense->id,
            'name' => $expense->name,
            'source' => $source,
            'mode' => $mode,
            'vendor_name' => $expense->vendor_name,
            'wedding_vendor_id' => $expense->wedding_vendor_id === null ? null : (string) $expense->wedding_vendor_id,
            'vendor' => $vendor === null ? null : [
                'id' => (string) $vendor->id,
                'vendor_name' => $vendor->vendor_name,
                'budget_category' => [
                    'id' => (string) $vendor->budgetCategory->id,
                    'name' => $vendor->budgetCategory->name,
                ],
                'booking_status' => $vendor->booking_status->value,
                'priority' => $vendor->priority->value,
            ],
            'amount' => $expense->amount,
            'paid_amount' => $expense->paid_amount,
            'expense_date' => $expense->expense_date->toDateString(),
            'description' => $expense->description,
            'notes' => $expense->notes,
            'permissions' => ['update' => $canManage, 'delete' => $canDelete || $obligationEligible],
            'obligation' => [
                'eligible' => $obligationEligible,
                'fingerprint' => $obligationEligible
                    ? $obligationFingerprint->handle($wedding, $actorId, null, $expense)
                    : null,
                'paid_amount' => $expense->paid_amount,
            ],
            'capabilities' => [
                'name' => $canManage && $isManual,
                'vendor' => $canManage && $isManual,
                'payee' => $canManage && $mode === 'manual_unlinked',
                'amount' => $canManage && $isManual,
                'expense_date' => $canManage && $isManual,
                'paid_amount' => $canManage,
                'description' => $canManage,
                'notes' => $canManage,
                'delete' => $canDelete,
            ],
        ];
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
