<?php

namespace App\Http\Controllers;

use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\ListWeddingVendors;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Http\Requests\WeddingVendors\DestroyWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\IndexWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\StoreWeddingVendorRequest;
use App\Http\Requests\WeddingVendors\UpdateWeddingVendorRequest;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeddingVendorController extends Controller
{
    public function index(IndexWeddingVendorRequest $request, Wedding $wedding, ListWeddingVendors $list): Response
    {
        Gate::authorize('viewAny', [WeddingVendor::class, $wedding]);
        $canManage = $request->user()->can('update', $wedding);
        $vendors = $list->handle($request->user(), $wedding, $request->filters());

        return Inertia::render('wedding-vendors/index', [
            'weddingId' => $wedding->id,
            'vendors' => [
                'data' => $vendors->getCollection()->map(fn (WeddingVendor $vendor): array => $this->vendorData($vendor, $canManage))->values()->all(),
                'links' => $vendors->linkCollection()->all(),
                'meta' => ['current_page' => $vendors->currentPage(), 'last_page' => $vendors->lastPage(),
                    'per_page' => $vendors->perPage(), 'total' => $vendors->total(), 'from' => $vendors->firstItem(), 'to' => $vendors->lastItem()],
            ],
            'filters' => $request->filters(),
            'defaults' => ['budget_category_id' => BudgetCategory::query()->whereNull('wedding_id')->where('name', 'Venue')->value('id'),
                'booking_status' => 'not_booked', 'priority' => 'low'],
            'availableCategories' => $this->categoryData($wedding, $canManage),
            'permissions' => ['create' => $canManage, 'create_custom_category' => $canManage],
        ]);
    }

    public function show(Request $request, Wedding $wedding, WeddingVendor $weddingVendor): Response
    {
        Gate::authorize('view', $weddingVendor);
        $weddingVendor = $wedding->weddingVendors()->whereHas('budgetCategory', fn (Builder $query) => $query
            ->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id)))
            ->with('budgetCategory')->findOrFail($weddingVendor->id);

        return Inertia::render('wedding-vendors/show', ['weddingId' => $wedding->id,
            'vendor' => $this->vendorData($weddingVendor->load('budgetCategory'), $request->user()->can('update', $wedding)),
        ]);
    }

    public function store(StoreWeddingVendorRequest $request, Wedding $wedding, CreateWeddingVendor $create): RedirectResponse
    {
        $vendor = $create->handle($request->user(), $wedding, $request->validated());

        return to_route('weddings.vendors.show', [$wedding, $vendor]);
    }

    public function update(UpdateWeddingVendorRequest $request, Wedding $wedding, WeddingVendor $weddingVendor, UpdateWeddingVendor $update): RedirectResponse
    {
        $update->handle($request->user(), $weddingVendor, $request->validated());

        return to_route('weddings.vendors.show', [$wedding, $weddingVendor]);
    }

    public function destroy(DestroyWeddingVendorRequest $request, Wedding $wedding, WeddingVendor $weddingVendor, DeleteWeddingVendor $delete): RedirectResponse
    {
        $delete->handle($request->user(), $weddingVendor, $request->validated());

        return to_route('weddings.vendors.index', $wedding);
    }

    /** @return array<string, mixed> */
    private function vendorData(WeddingVendor $vendor, bool $canManage): array
    {
        return ['id' => $vendor->id, 'vendor_name' => $vendor->vendor_name,
            'budget_category' => ['id' => $vendor->budgetCategory->id, 'name' => $vendor->budgetCategory->name,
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
            ->map(fn (BudgetCategory $category): array => ['id' => $category->id, 'name' => $category->name,
                'is_predefined' => $category->wedding_id === null,
                'permissions' => ['update' => $canManage && $category->wedding_id !== null,
                    'delete' => $canManage && $category->wedding_id !== null && ! $category->getAttribute('budgets_exists') && ! $category->getAttribute('wedding_vendors_exists')]])->all());
    }
}
