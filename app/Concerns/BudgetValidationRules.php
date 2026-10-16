<?php

namespace App\Concerns;

use App\Models\Wedding;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

trait BudgetValidationRules
{
    use BudgetCategoryValidationRules;
    use FinancialValidationRules;

    /** @return array<string, mixed> */
    protected function budgetRules(Wedding $wedding, bool $updating = false): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'estimated_amount' => [...($updating ? ['sometimes'] : []), ...$this->moneyRules()],
            'notes' => ['sometimes', 'nullable', 'string'],
            'budget_category_id' => [
                ...($updating ? ['sometimes', 'required'] : ['required_without:custom_category_name']),
                'integer', 'prohibits:custom_category_name',
                Rule::exists('budget_categories', 'id')->where(fn (Builder $query) => $query
                    ->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id))),
            ],
            'custom_category_name' => [
                ...($updating ? ['sometimes'] : ['required_without:budget_category_id']),
                ...($updating ? $this->categoryNameRules() : array_slice($this->categoryNameRules(), 1)),
                'prohibits:budget_category_id',
            ],
            ...$this->financialAuthorityRules(),
        ];
    }
}
