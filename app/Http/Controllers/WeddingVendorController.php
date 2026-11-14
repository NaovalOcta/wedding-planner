<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Actions\Weddings\ResolveNavigationContext;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(IndexWeddingVendorRequest $request, Wedding $wedding, ListWeddingVendors $list): Response
    {
        Gate::authorize('viewAny', [WeddingVendor::class, $wedding]);
        $request->attributes->set(ResolveNavigationContext::class, $wedding);
        request()->attributes->set(ResolveNavigationContext::class, $wedding);
        $canManage = $request->user()->can('update', $wedding);
        $vendors = $list->handle($request->user(), $wedding, $request->filters());

        return Inertia::render('wedding-vendors/index', [
            'weddingId' => $this->exactIdentifier($wedding),
            'vendors' => [
                'data' => $vendors->getCollection()->map(fn (WeddingVendor $vendor): array => $this->vendorData($vendor, $canManage))->values()->all(),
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
        ]);
    }

    public function show(Request $request, Wedding $wedding, WeddingVendor $weddingVendor): RedirectResponse
    {
        Gate::authorize('view', $weddingVendor);
        $weddingVendor = $wedding->weddingVendors()->whereHas('budgetCategory', fn (Builder $query) => $query
            ->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id)))
            ->with('budgetCategory')->findOrFail($weddingVendor->id);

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

    public function destroy(DestroyWeddingVendorRequest $request, Wedding $wedding, WeddingVendor $weddingVendor, DeleteWeddingVendor $delete, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, fn () => $delete->handle($request->user(), $weddingVendor, $request->validated()));

        return $context->destination($request->user(), $wedding, $filters);
    }

    public function bulkDestroy(BulkDestroyWeddingVendorRequest $request, Wedding $wedding, DeleteWeddingVendors $delete, ResolveWeddingVendorIndexContext $context): RedirectResponse
    {
        $filters = $context->filters($request, $wedding);
        $this->writer($request, $wedding, fn (Wedding $locked) => $delete->handle($request->user(), $locked, $request->validated()));

        return $context->destination($request->user(), $wedding, $filters);
    }

    /** @return array<string, mixed> */
    private function vendorData(WeddingVendor $vendor, bool $canManage): array
    {
        return ['id' => $this->exactIdentifier($vendor), 'vendor_name' => $vendor->vendor_name,
            'budget_category' => ['id' => $this->exactIdentifier($vendor->budgetCategory), 'name' => $vendor->budgetCategory->name,
                'is_predefined' => $vendor->budgetCategory->wedding_id === null],
            'booking_status' => $vendor->booking_status->value, 'priority' => $vendor->priority->value,
            'contact_person' => $vendor->contact_person, 'phone_number' => $vendor->phone_number, 'email' => $vendor->email,
            'agreed_price' => $vendor->agreed_price, 'notes' => $vendor->notes,
            'created_at' => $vendor->created_at?->toISOString(), 'updated_at' => $vendor->updated_at?->toISOString(),
            'permissions' => ['update' => $canManage, 'delete' => $canManage]];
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
