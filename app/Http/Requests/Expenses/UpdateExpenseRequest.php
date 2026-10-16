<?php

namespace App\Http\Requests\Expenses;

use App\Concerns\ExpenseValidationRules;
use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExpenseRequest extends FormRequest
{
    use ExpenseValidationRules;

    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense instanceof Expense && (bool) $this->user()?->can('update', $expense);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->trimFinancialStrings($this->all(), ['vendor_name']));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->expenseRules(true);
    }
}
