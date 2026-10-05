<?php

namespace App\Http\Requests\Expenses;

use App\Concerns\ExpenseValidationRules;
use App\Models\Budget;
use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;

class StoreExpenseRequest extends FormRequest
{
    use ExpenseValidationRules;

    public function authorize(): bool
    {
        $budget = $this->route('budget');

        return $budget instanceof Budget && (bool) $this->user()?->can('create', [Expense::class, $budget]);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->trimFinancialStrings($this->all(), ['vendor_name']));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->expenseRules(false);
    }
}
