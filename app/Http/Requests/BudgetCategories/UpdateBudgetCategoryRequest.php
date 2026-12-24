<?php

namespace App\Http\Requests\BudgetCategories;

use App\Actions\WeddingVendors\ResolveWeddingVendorIndexContext;
use App\Concerns\BudgetCategoryValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\FinancialValidationRules;
use App\Models\BudgetCategory;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class UpdateBudgetCategoryRequest extends FormRequest
{
    use BudgetCategoryValidationRules;
    use ExpectsPlanningCycle;
    use FinancialValidationRules;

    protected function failedValidation(Validator $validator): void
    {
        $vendor = app(ResolveWeddingVendorIndexContext::class)->categoryReturn($this, $this->route('wedding'));
        if ($vendor !== null) {
            throw (new ValidationException($validator))->errorBag('budgetCategory')->redirectTo($vendor->getTargetUrl());
        }

        parent::failedValidation($validator);
    }

    public function authorize(): bool
    {
        $category = $this->route('budget_category');

        return $category instanceof BudgetCategory && (bool) $this->user()?->can('update', $category);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->trimFinancialStrings($this->all(), ['name']));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), 'name' => $this->categoryNameRules(), ...$this->financialAuthorityRules()];
    }
}
