<?php

namespace App\Concerns;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorPriority;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

trait WeddingVendorQueryRules
{
    use FinancialValidationRules;

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function vendorQueryRules(Wedding $wedding, array $input = []): array
    {
        $rules = [
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'budget_category_id' => ['sometimes', 'required', 'integer', Rule::exists('budget_categories', 'id')
                ->where(fn (Builder $query) => $query->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id)))],
            'booking_status' => ['sometimes', 'required', Rule::enum(WeddingVendorBookingStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(WeddingVendorPriority::class)],
            'sort' => ['sometimes', 'required', Rule::in(['vendor_name', 'category', 'booking_status', 'priority', 'agreed_price', 'contact_person', 'phone_number', 'email', 'created_at', 'updated_at'])],
            'direction' => ['sometimes', 'required', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', Rule::in([15, 30, 50, 100])],
            'budget_q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'budget_page' => ['sometimes', 'required', 'integer', 'min:1'],
            'budget_per_page' => ['sometimes', 'required', 'integer', Rule::in([15, 30, 50])],
            'budget_match_category_id' => ['sometimes', 'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($wedding): void {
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
        ];

        return [...$rules, ...array_fill_keys(array_diff(array_keys($input), array_keys($rules)), ['missing'])];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    protected function vendorSelectorRules(array $input = []): array
    {
        $rules = ['vendor_q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vendor_page' => ['sometimes', 'required', 'integer', 'min:1'],
            'vendor_per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50']];

        return [...$rules, ...array_fill_keys(array_diff(array_keys($input), array_keys($rules)), ['missing'])];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function normalizeVendorQuery(array $data): array
    {
        return $this->trimFinancialStrings($data, ['q', 'vendor_q', 'budget_q']);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function vendorQueryDefaults(array $data): array
    {
        return [...['q' => '', 'sort' => 'created_at', 'direction' => 'desc', 'per_page' => 15, 'page' => 1], ...$data];
    }
}
