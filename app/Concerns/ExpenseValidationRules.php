<?php

namespace App\Concerns;

use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

trait ExpenseValidationRules
{
    use FinancialValidationRules;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function expenseRules(Wedding $wedding, bool $updating = false, ?Expense $expense = null, array $data = []): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];
        $selectedId = array_key_exists('wedding_vendor_id', $data) ? $data['wedding_vendor_id'] : $expense?->wedding_vendor_id;

        return [
            'wedding_vendor_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('wedding_vendors', 'id')->where(fn (Builder $query) => $query->where('wedding_id', $wedding->id))],
            'vendor_name' => $selectedId !== null ? ['missing'] : ['sometimes', 'nullable', 'string', 'max:255'],
            'amount' => [...($updating ? ['sometimes'] : []), ...$this->moneyRules()],
            'expense_date' => [...$required, 'date_format:Y-m-d'],
            'description' => [...$required, 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'budget_category_id' => ['missing'],
            ...$this->financialAuthorityRules(),
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function normalizeExpenseInput(array $data): array
    {
        $data = $this->trimFinancialStrings($data, ['vendor_name', 'description']);
        if (array_key_exists('vendor_name', $data) && $data['vendor_name'] === '') {
            $data['vendor_name'] = null;
        }

        return $data;
    }
}
