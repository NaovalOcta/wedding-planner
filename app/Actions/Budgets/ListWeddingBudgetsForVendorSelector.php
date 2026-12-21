<?php

namespace App\Actions\Budgets;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ListWeddingBudgetsForVendorSelector
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function handle(User $user, Wedding $wedding, array $filters): array
    {
        $wedding = Wedding::query()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('view', $wedding);
        $filters = Validator::make($filters, $this->rules($wedding, $filters))->validate();
        $search = $filters['budget_q'] ?? '';
        $page = (int) ($filters['budget_page'] ?? 1);
        $perPage = (int) ($filters['budget_per_page'] ?? 15);

        $query = $wedding->budgets()->getQuery()
            ->select('budgets.*')
            ->join('budget_categories', 'budget_categories.id', '=', 'budgets.budget_category_id')
            ->where(fn (Builder $query): Builder => $query->whereNull('budget_categories.wedding_id')
                ->orWhere('budget_categories.wedding_id', $wedding->id))
            ->with('budgetCategory');

        if ($search !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn (Builder $query): Builder => $query
                ->whereRaw("budgets.name COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("budget_categories.name COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'", [$term]));
        }

        if (isset($filters['budget_match_category_id'])) {
            $query->orderByRaw('CASE WHEN budgets.budget_category_id = ? THEN 0 ELSE 1 END', [
                $filters['budget_match_category_id'],
            ]);
        }

        $paginator = $this->paginate($query->orderByRaw('budgets.name COLLATE utf8mb4_unicode_ci ASC')
            ->orderBy('budgets.id'), $perPage, $page);

        return [
            'data' => $paginator->getCollection()->map(fn (Budget $budget): array => $this->budgetData($budget))->values()->all(),
            'links' => $paginator->linkCollection()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * @param  Builder<Budget>  $query
     * @return LengthAwarePaginator<int, Budget>
     */
    private function paginate(Builder $query, int $perPage, int $page): LengthAwarePaginator
    {
        $total = $query->toBase()->getCountForPagination();
        $lastPage = max(1, intdiv($total, $perPage) + ($total % $perPage > 0 ? 1 : 0));
        if ($page > $lastPage) {
            return new LengthAwarePaginator($query->getModel()->newCollection(), $total, $perPage, $page, [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'budget_page',
            ]);
        }

        return $query->paginate($perPage, ['budgets.*'], 'budget_page', $page, $total);
    }

    /** @return array<string, mixed> */
    private function rules(Wedding $wedding, array $input): array
    {
        return [
            'budget_q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'budget_page' => ['sometimes', 'required', 'integer', 'min:1'],
            'budget_per_page' => ['sometimes', 'required', 'integer', 'in:15,30,50'],
            'budget_match_category_id' => ['sometimes', 'nullable', 'string',
                function (string $attribute, mixed $value, \Closure $fail) use ($wedding): void {
                    if ($value === null) {
                        return;
                    }

                    try {
                        $id = (new ParseChecklistTaskIdentifier)->handle($value);
                    } catch (\InvalidArgumentException) {
                        $fail(__('The selected category is unavailable for this Wedding.'));

                        return;
                    }

                    if (! $wedding->budgetCategories()->whereKey($id)->exists()
                        && ! BudgetCategory::query()->whereKey($id)->whereNull('wedding_id')->exists()) {
                        $fail(__('The selected category is unavailable for this Wedding.'));
                    }
                }],
            ...array_fill_keys(array_diff(array_keys($input), [
                'budget_q',
                'budget_page',
                'budget_per_page',
                'budget_match_category_id',
            ]), ['missing']),
        ];
    }

    /** @return array<string, string> */
    private function budgetData(Budget $budget): array
    {
        return [
            'id' => (string) $budget->id,
            'name' => $budget->name,
            'budget_category_id' => (string) $budget->budget_category_id,
            'budget_category_name' => $budget->budgetCategory->name,
        ];
    }
}
