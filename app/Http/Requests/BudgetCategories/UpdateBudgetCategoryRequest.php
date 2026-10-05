<?php

namespace App\Http\Requests\BudgetCategories;

use App\Concerns\BudgetCategoryValidationRules;
use App\Concerns\FinancialValidationRules;
use App\Models\BudgetCategory;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBudgetCategoryRequest extends FormRequest
{
    use BudgetCategoryValidationRules;
    use FinancialValidationRules;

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
        return ['name' => $this->categoryNameRules(), ...$this->financialAuthorityRules()];
    }
}
