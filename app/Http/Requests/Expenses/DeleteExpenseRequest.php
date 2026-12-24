<?php

namespace App\Http\Requests\Expenses;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\FinancialValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class DeleteExpenseRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use FinancialValidationRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->obligationTerminationRules()];
    }
}
