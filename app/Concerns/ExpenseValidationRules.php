<?php

namespace App\Concerns;

use App\Models\Expense;
use App\Models\Wedding;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'paid_amount' => [...($updating ? ['sometimes'] : []), ...$this->moneyRules()],
            'expense_date' => [...$required, 'date_format:Y-m-d'],
            'description' => [...$required, 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'budget_category_id' => ['missing'],
            ...$this->financialAuthorityRules(),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function validatePaymentPair(array $data, ?Expense $expense = null): void
    {
        $amount = $data['amount'] ?? $expense?->amount;
        $paid = array_key_exists('paid_amount', $data) ? $data['paid_amount'] : $expense?->paid_amount;
        if ($paid !== null && $amount !== null && BigDecimal::of($paid)->isGreaterThan($amount)) {
            throw ValidationException::withMessages(['paid_amount' => 'Pembayaran tidak boleh melebihi jumlah pengeluaran.']);
        }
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
