<?php

namespace App\Http\Requests\Budgets;

use App\Concerns\BudgetBulkDeletionRules;
use App\Concerns\ExpectsPlanningCycle;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class BulkDeleteBudgetsRequest extends FormRequest
{
    use BudgetBulkDeletionRules;
    use ExpectsPlanningCycle;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->bulkDeletionRules()];
    }
}
