<?php

namespace App\Http\Requests\WeddingVendors;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\WeddingVendorQueryRules;
use App\Models\Budget;
use App\Models\Wedding;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class VendorSelectorRequest extends FormRequest
{
    use WeddingVendorQueryRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');
        $budget = $this->route('budget');
        if (! $wedding instanceof Wedding || ! $budget instanceof Budget || $budget->wedding_id !== $wedding->id) {
            return false;
        }

        $duplicateLookup = array_intersect(
            array_keys($this->query()),
            ['expense_duplicate_name', 'expense_duplicate_vendor_id', 'expense_duplicate_exclude_id'],
        ) !== [];

        return (bool) $this->user()?->can($duplicateLookup ? 'update' : 'view', $wedding);
    }

    protected function prepareForValidation(): void
    {
        $query = $this->normalizeVendorQuery($this->query());
        if (isset($query['expense_duplicate_name']) && is_string($query['expense_duplicate_name'])) {
            $query['expense_duplicate_name'] = trim($query['expense_duplicate_name']);
        }
        $this->replace($query);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        $budget = $this->route('budget');
        abort_unless($wedding instanceof Wedding && $budget instanceof Budget, 404);
        $input = $this->all();
        $rules = [
            ...$this->vendorSelectorRules(Arr::only($input, ['vendor_q', 'vendor_page', 'vendor_per_page'])),
            'expense_duplicate_name' => ['sometimes', 'required_with:expense_duplicate_vendor_id', 'string', 'max:255'],
            'expense_duplicate_vendor_id' => ['sometimes', 'required_with:expense_duplicate_name', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($wedding): void {
                    try {
                        $vendorId = (new ParseChecklistTaskIdentifier)->handle($value);
                    } catch (\InvalidArgumentException) {
                        $fail(__('The selected Vendor is unavailable for this Wedding.'));

                        return;
                    }

                    if (! $wedding->weddingVendors()->whereKey($vendorId)->exists()) {
                        $fail(__('The selected Vendor is unavailable for this Wedding.'));
                    }
                }],
            'expense_duplicate_exclude_id' => ['sometimes', 'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($budget): void {
                    if ($value === null) {
                        return;
                    }

                    try {
                        $expenseId = (new ParseChecklistTaskIdentifier)->handle($value);
                    } catch (\InvalidArgumentException) {
                        $fail(__('The selected Expense is unavailable for this Budget.'));

                        return;
                    }

                    if (! $budget->expenses()->whereKey($expenseId)->exists()) {
                        $fail(__('The selected Expense is unavailable for this Budget.'));
                    }
                }],
        ];

        return [...$rules, ...array_fill_keys(array_diff(array_keys($input), array_keys($rules)), ['missing'])];
    }

    protected function getRedirectUrl(): string
    {
        return route('weddings.budgets.show', [$this->route('wedding'), $this->route('budget')]);
    }
}
