<?php

namespace App\Http\Requests\Expenses;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\ExpenseValidationRules;
use App\Models\Budget;
use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;

class StoreExpenseRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use ExpenseValidationRules;

    public function authorize(): bool
    {
        $budget = $this->route('budget');

        return $budget instanceof Budget && (bool) $this->user()?->can('create', [Expense::class, $budget]);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeExpenseInput($this->all()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $budget = $this->route('budget');
        abort_unless($budget instanceof Budget, 404);

        return [...$this->planningCycleRules(), ...$this->expenseRules($budget->wedding, data: $this->all())];
    }
}
