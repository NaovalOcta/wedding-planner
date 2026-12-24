<?php

namespace App\Http\Requests\Budgets;

use App\Concerns\BudgetValidationRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Budget;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class StoreBudgetRequest extends FormRequest
{
    use BudgetValidationRules;
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [Budget::class, $wedding]);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->trimFinancialStrings($this->all(), ['name', 'custom_category_name']));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        abort_unless($wedding instanceof Wedding, 404);

        return [...$this->planningCycleRules(), ...$this->budgetRules($wedding)];
    }
}
