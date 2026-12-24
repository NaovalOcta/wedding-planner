<?php

namespace App\Http\Requests\Expenses;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\ExpenseValidationRules;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExpenseRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use ExpenseValidationRules;

    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense instanceof Expense && (bool) $this->user()?->can('update', $expense);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeExpenseInput($this->all()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        $expense = $this->route('expense');
        abort_unless($wedding instanceof Wedding && $expense instanceof Expense, 404);

        return [...$this->planningCycleRules(), ...$this->expenseRules($wedding, true, $expense, $this->all())];
    }
}
