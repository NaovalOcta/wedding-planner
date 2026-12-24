<?php

namespace App\Http\Controllers;

use App\Actions\Budgets\ListWeddingBudgetsForVendorSelector;
use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Actions\WeddingVendors\BuildVendorObligationFingerprint;
use App\Actions\WeddingVendors\BuildWeddingVendorDeletionFingerprints;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendors;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Actions\WeddingVendors\ResolveWeddingVendorIndexContext;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\WeddingVendors\BulkDestroyWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\DestroyWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\IndexWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\StoreWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\UpdateWeddingVendorRequest;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeddingVendorController extends Controller
{
    use LocksWeddingCycle;

    public static function identifierPattern(): string
    {
        $maximum = (string) PHP_INT_MAX;
        $length = strlen($maximum);
        $patterns = ['[1-9][0-9]{0,'.($length - 2).'}', $maximum];
        for ($position = 0; $position < $length; $position++) {
            $lowest = $position === 0 ? 1 : 0;
            $highest = (int) $maximum[$position] - 1;
            if ($highest < $lowest) {
                continue;
            }
            $digit = $lowest === $highest ? (string) $lowest : '['.$lowest.'-'.$highest.']';
            $patterns[] = substr($maximum, 0, $position).$digit.'[0-9]{'.($length - $position - 1).'}';
        }

        return '(?:'.implode('|', $patterns).')';
    }

    public function index(
        IndexWeddingVendorRequest $request,
        Wedding $wedding,
        ListWeddingVendors $list,
        ListWeddingBudgetsForVendorSelector $listBudgets,
        BuildWeddingVendorDeletionFingerprints $deletionFingerprints,
        BuildVendorObligationFingerprint $obligationFingerprints,
    ): Response {
        Gate::authorize('viewAny', [WeddingVendor::class, $wedding]);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        request()->attributes->set(ResolveNavigationContext::class, $wedding);
        $canManage = $request->user()->can('update', $wedding);
        $vendors = $list->handle($request->user(), $wedding, $request->filters());
        $fingerprints = $canManage
            ? $deletionFingerprints->handle($wedding, $vendors->getCollection())
            : [];

        return Inertia::render('wedding-vendors/index', [
            'weddingId' => $this->exactIdentifier($wedding),
            'vendors' => [
                'data' => $vendors->getCollection()->map(fn (WeddingVendor $vendor): array => $this->vendorData(
                    $vendor,
                    $canManage,
                    $wedding,
                    $request->user()->id,
                    $fingerprints[(string) $vendor->id] ?? null,
                    $obligationFingerprints,
                ))->values()->all(),
                'links' => $vendors->linkCollection()->all(),
                'meta' => ['current_page' => $vendors->currentPage(), 'last_page' => $vendors->lastPage(),
                    'per_page' => $vendors->perPage(), 'total' => $vendors->total(), 'from' => $vendors->firstItem(), 'to' => $vendors->lastItem()],
            ],
            'filters' => $this->exactFilters($request->filters()),
            'defaults' => ['budget_category_id' => ($venue = BudgetCategory::query()->whereNull('wedding_id')->where('name', 'Venue')->first()) === null
                ? null : $this->exactIdentifier($venue),
                'booking_status' => 'not_booked', 'priority' => 'low'],
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create' => $canManage, 'create_custom_category' => $canManage],
            'budgetSelector' => Inertia::optional(function () use ($listBudgets, $request, $wedding): array {
                return $listBudgets->handle($request->user(), $wedding, Arr::only($request->validated(), [
                    'budget_q',
                    'budget_page',
                    'budget_per_page',
                    'budget_match_category_id',
                ]));
            }),
        ]);
    }

    public function show(Request $request, Wedding $wedding, WeddingVendor $weddingVendor): RedirectResponse
    {
        Gate::authorize('view', $weddingVendor);
        $weddingVendor = $wedding->weddingVendors()->whereHas('budgetCategory', fn (Builder $query) => $query
            ->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id)))
            ->with(['budgetCategory', 'budget.budgetCategory'])->findOrFail($weddingVendor->id);

        return to_route('weddings.vendors.index', $wedding);
    }

    public function store(StoreWeddingVendorRequest $request, Wedding $wedding, CreateWeddingVendor $create, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, fn () => $create->handle($request->user(), $wedding, $request->validated()));

        return $context->destination($request->user(), $wedding, $filters, created: true);
    }

    public function update(UpdateWeddingVendorRequest $request, Wedding $wedding, WeddingVendor $weddingVendor, UpdateWeddingVendor $update, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, fn () => $update->handle($request->user(), $weddingVendor, $request->validated()));

        return $context->destination($request->user(), $wedding, $filters);
    }

    public function destroy(DestroyWeddingVendorRequest $request, Wedding $wedding, string $weddingVendor, DeleteWeddingVendor $delete, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, function (Wedding $locked) use ($request, $weddingVendor, $delete): void {
            $resolved = $locked->weddingVendors()->find($weddingVendor);
            if ($resolved === null) {
                Gate::forUser($request->user())->authorize('update', $locked);
                $delete->replay($request->user(), $locked, $weddingVendor, $request->validated());

                return;
            }

            $delete->handle($request->user(), $resolved, $request->validated());
        });

        return $context->destination($request->user(), $wedding, $filters);
    }

    public function bulkDestroy(BulkDestroyWeddingVendorRequest $request, Wedding $wedding, DeleteWeddingVendors $delete, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, fn (Wedding $locked) => $delete->handle($request->user(), $locked, $request->validated()));

        return $context->destination($request->user(), $wedding, $filters);
    }

    /** @return array<string, mixed> */
    private function vendorData(
        WeddingVendor $vendor,
        bool $canManage,
        Wedding $wedding,
        int $actorId,
        ?string $deletionFingerprint,
        BuildVendorObligationFingerprint $obligationFingerprint,
    ): array {
        $budget = $vendor->budget;
        $budgetCategory = $budget?->budgetCategory;
        if ($vendor->budget_id !== null && ($budget === null
            || $budgetCategory === null
            || $budget->wedding_id !== $wedding->id
            || ($budgetCategory->wedding_id !== null && $budgetCategory->wedding_id !== $wedding->id))) {
            abort(404);
        }

        return ['id' => $this->exactIdentifier($vendor), 'vendor_name' => $vendor->vendor_name,
            'budget_category' => ['id' => $this->exactIdentifier($vendor->budgetCategory), 'name' => $vendor->budgetCategory->name,
                'is_predefined' => $vendor->budgetCategory->wedding_id === null],
            'booking_status' => $vendor->booking_status->value, 'priority' => $vendor->priority->value,
            'contact_person' => $vendor->contact_person, 'phone_number' => $vendor->phone_number, 'email' => $vendor->email,
            'agreed_price' => $vendor->agreed_price, 'notes' => $vendor->notes,
            'budget_id' => $budget === null ? null : $this->exactIdentifier($budget),
            'budget' => $budget === null ? null : [
                'id' => $this->exactIdentifier($budget),
                'name' => $budget->name,
                'budget_category_id' => $this->exactIdentifier($budget->budgetCategory),
                'budget_category_name' => $budget->budgetCategory->name,
            ],
            'financial_sync_state' => $vendor->financial_sync_state?->value ?? 'pending_review',
            'financial_sync_reason' => match ($vendor->financial_sync_state?->value) {
                'pending_review' => __('This Vendor’s legacy financial record requires review before synchronization.'),
                'blocked' => __('This Vendor’s financial record is blocked from synchronization.'),
                default => null,
            },
            'can_edit_agreement' => $canManage
                && $vendor->financial_sync_state?->value === 'enabled'
                && $vendor->booking_status->value !== 'cancelled',
            'obligation' => $this->obligationData($vendor, $canManage, $wedding, $actorId, $obligationFingerprint),
            'deletion_fingerprint' => $deletionFingerprint,
            'created_at' => $vendor->created_at?->toISOString(), 'updated_at' => $vendor->updated_at?->toISOString(),
            'permissions' => ['update' => $canManage, 'delete' => $canManage]];
    }

    /** @return array{eligible: bool, fingerprint: string|null, paid_amount: string|null} */
    private function obligationData(
        WeddingVendor $vendor,
        bool $canManage,
        Wedding $wedding,
        int $actorId,
        BuildVendorObligationFingerprint $obligationFingerprint,
    ): array {
        $expense = $vendor->canonicalExpense;
        $eligible = $canManage
            && $expense !== null
            && $vendor->financial_sync_state?->value === 'enabled'
            && $expense->paid_amount !== null
            && BigDecimal::of((string) $expense->paid_amount)->isZero()
            && $expense->payment_history_protected === false;

        return [
            'eligible' => $eligible,
            'fingerprint' => $eligible ? $obligationFingerprint->handle($wedding, $actorId, $vendor, $expense) : null,
            'paid_amount' => $expense?->paid_amount,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function categoryData(Wedding $wedding, bool $canManage): array
    {
        return array_values(BudgetCategory::availableFor($wedding)->withExists(['budgets', 'weddingVendors'])
            ->orderByRaw('wedding_id IS NOT NULL')->orderBy('name')->orderBy('id')->get()
            ->map(fn (BudgetCategory $category): array => ['id' => $this->exactIdentifier($category), 'name' => $category->name,
                'is_predefined' => $category->wedding_id === null,
                'permissions' => ['update' => $canManage && $category->wedding_id !== null,
                    'delete' => $canManage && $category->wedding_id !== null && ! $category->getAttribute('budgets_exists') && ! $category->getAttribute('wedding_vendors_exists')]])->all());
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function exactFilters(array $filters): array
    {
        if (isset($filters['budget_category_id'])) {
            $filters['budget_category_id'] = (string) (new ParseChecklistTaskIdentifier)->handle(filter_var($filters['budget_category_id'], FILTER_VALIDATE_INT));
        }

        return $filters;
    }

    private function exactIdentifier(Model $model): string
    {
        try {
            return (string) (new ParseChecklistTaskIdentifier)->modelKey($model);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
    }
}
