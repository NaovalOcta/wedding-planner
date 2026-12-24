<?php

namespace App\Actions\WeddingVendors;

use App\Concerns\WeddingVendorQueryRules;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ListWeddingVendors
{
    use WeddingVendorQueryRules;

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, WeddingVendor>
     */
    public function handle(User $user, Wedding $wedding, array $filters): LengthAwarePaginator
    {
        $wedding = $this->authorizedWedding($user, $wedding);
        $filters = $this->vendorQueryDefaults(Validator::make($this->normalizeVendorQuery($filters), $this->vendorQueryRules($wedding, $filters))->validate());
        $query = $this->baseQuery($wedding, $filters['q'] ?? '');
        foreach (['budget_category_id', 'booking_status', 'priority'] as $key) {
            if (isset($filters[$key])) {
                $query->where('wedding_vendors.'.$key, $filters[$key]);
            }
        }
        $sort = $filters['sort'];
        $direction = $filters['direction'] === 'asc' ? 'asc' : 'desc';
        if ($sort === 'booking_status' || $sort === 'priority') {
            $expression = $sort === 'booking_status'
                ? "CASE wedding_vendors.booking_status WHEN 'not_booked' THEN 0 WHEN 'booked' THEN 1 WHEN 'cancelled' THEN 2 END"
                : "CASE wedding_vendors.priority WHEN 'low' THEN 0 WHEN 'medium' THEN 1 WHEN 'high' THEN 2 WHEN 'urgent' THEN 3 END";
            $query->orderByRaw($expression.' '.$direction);
        } else {
            $columns = ['vendor_name' => 'wedding_vendors.vendor_name', 'category' => 'budget_categories.name',
                'agreed_price' => 'wedding_vendors.agreed_price', 'contact_person' => 'wedding_vendors.contact_person',
                'phone_number' => 'wedding_vendors.phone_number', 'email' => 'wedding_vendors.email',
                'created_at' => 'wedding_vendors.created_at', 'updated_at' => 'wedding_vendors.updated_at'];
            $column = $columns[$sort];
            if (in_array($sort, ['agreed_price', 'contact_person', 'phone_number', 'email'], true)) {
                $query->orderByRaw($column.' IS NULL');
            }
            $query->orderBy($column, $direction);
        }

        return $this->paginate($query->orderBy('wedding_vendors.id', $direction), (int) $filters['per_page'], (int) $filters['page'], 'page')
            ->appends(Arr::except($filters, ['page']));
    }

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, WeddingVendor>
     */
    public function selector(User $user, Wedding $wedding, array $filters): LengthAwarePaginator
    {
        $wedding = $this->authorizedWedding($user, $wedding);
        $filters = Validator::make($this->normalizeVendorQuery($filters), $this->vendorSelectorRules($filters))->validate();

        $query = $this->baseQuery($wedding, $filters['vendor_q'] ?? '')->orderByDesc('wedding_vendors.created_at')->orderByDesc('wedding_vendors.id');

        return $this->paginate($query, (int) ($filters['vendor_per_page'] ?? 20), (int) ($filters['vendor_page'] ?? 1), 'vendor_page')
            ->appends(Arr::except($filters, ['vendor_page']));
    }

    /**
     * @param  Builder<WeddingVendor>  $query
     * @return LengthAwarePaginator<int, WeddingVendor>
     */
    private function paginate(Builder $query, int $perPage, int $page, string $pageName): LengthAwarePaginator
    {
        $total = $query->toBase()->getCountForPagination();
        $lastPage = max(1, intdiv($total, $perPage) + ($total % $perPage > 0 ? 1 : 0));
        if ($page > $lastPage) {
            return new LengthAwarePaginator($query->getModel()->newCollection(), $total, $perPage, $page,
                ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName]);
        }

        return $query->paginate($perPage, ['wedding_vendors.*'], $pageName, $page, $total);
    }

    private function authorizedWedding(User $user, Wedding $wedding): Wedding
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('viewAny', [WeddingVendor::class, $wedding]);

        return $wedding;
    }

    /** @return Builder<WeddingVendor> */
    private function baseQuery(Wedding $wedding, string $search): Builder
    {
        $query = $wedding->weddingVendors()->getQuery()->select('wedding_vendors.*')
            ->join('budget_categories', 'budget_categories.id', '=', 'wedding_vendors.budget_category_id')
            ->where(fn (Builder $query) => $query->whereNull('budget_categories.wedding_id')->orWhere('budget_categories.wedding_id', $wedding->id))
            ->with(['budgetCategory', 'budget.budgetCategory', 'canonicalExpense']);
        if ($search !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function (Builder $query) use ($term): void {
                foreach (['wedding_vendors.vendor_name', 'budget_categories.name', 'wedding_vendors.contact_person',
                    'wedding_vendors.phone_number', 'wedding_vendors.email', 'wedding_vendors.notes'] as $column) {
                    $query->orWhereRaw($column." COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        return $query;
    }
}
