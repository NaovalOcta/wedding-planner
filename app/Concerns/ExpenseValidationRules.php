<?php

namespace App\Concerns;

trait ExpenseValidationRules
{
    use FinancialValidationRules;

    /** @return array<string, mixed> */
    protected function expenseRules(bool $updating = false): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return [
            'vendor_name' => [...$required, 'string', 'max:255'],
            'amount' => [...($updating ? ['sometimes'] : []), ...$this->moneyRules()],
            'expense_date' => [...$required, 'date_format:Y-m-d'],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'budget_category_id' => ['missing'],
            ...$this->financialAuthorityRules(),
        ];
    }
}
