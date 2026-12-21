<?php

namespace App\Concerns;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Models\Expense;
use App\Models\Wedding;
use Brick\Math\BigDecimal;
use Closure;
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
            'wedding_vendor_id' => ['sometimes', 'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($wedding): void {
                    try {
                        $id = (new ParseChecklistTaskIdentifier)->handle($value);
                    } catch (\InvalidArgumentException) {
                        $fail(__('The selected Vendor is unavailable for this Wedding.'));

                        return;
                    }

                    if (! $wedding->weddingVendors()->whereKey($id)->exists()) {
                        $fail(__('The selected Vendor is unavailable for this Wedding.'));
                    }
                }],
            'vendor_name' => $selectedId !== null ? ['missing'] : ['sometimes', 'nullable', 'string', 'max:255'],
            'amount' => [...($updating ? ['sometimes'] : []), ...$this->moneyRules()],
            'paid_amount' => [...($updating ? ['sometimes'] : ['present']), 'nullable', ...array_slice($this->moneyRules(), 1)],
            'expense_date' => [...$required, 'date_format:Y-m-d'],
            'name' => [...($updating ? ['sometimes', 'required'] : ['required']), 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'budget_category_id' => ['missing'],
            ...$this->financialAuthorityRules(),
            ...array_fill_keys(['source', 'canonical_vendor_id', 'payment_history_protected', 'financial_sync_state', 'mode'], ['missing']),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function validatePaymentPair(array $data, ?Expense $expense = null): void
    {
        $amount = $data['amount'] ?? $expense?->amount;
        $paid = array_key_exists('paid_amount', $data) ? $data['paid_amount'] : $expense?->paid_amount;
        if (($expense !== null && array_key_exists('paid_amount', $data)
                && $data['paid_amount'] === null && $expense->paid_amount !== null)) {
            throw ValidationException::withMessages([
                'paid_amount' => __('A known payment amount cannot be replaced with an unknown value.'),
            ]);
        }
        if ($paid !== null && $amount !== null && BigDecimal::of($paid)->isGreaterThan($amount)) {
            throw ValidationException::withMessages(['paid_amount' => 'Pembayaran tidak boleh melebihi jumlah pengeluaran.']);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function normalizeExpenseInput(array $data): array
    {
        $data = $this->trimFinancialStrings($data, ['name', 'vendor_name', 'description', 'notes']);
        foreach (['name', 'vendor_name', 'description', 'notes'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] === '') {
                $data[$key] = $key === 'name' ? '' : null;
            }
        }

        return $data;
    }
}
