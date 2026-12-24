<?php

namespace App\Concerns;

use App\Models\BudgetCategory;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

trait BudgetCategoryValidationRules
{
    /** @return list<string> */
    protected function categoryNameRules(): array
    {
        return ['required', 'string', 'max:255', 'regex:/[\\p{L}\\p{N}]/u'];
    }

    protected function ensureCategoryNameAvailable(Wedding $wedding, string $name, ?int $exceptId = null, string $field = 'name'): void
    {
        if (BudgetCategory::availableFor($wedding)->where('name', $name)
            ->when($exceptId !== null, fn (Builder $query): Builder => $query->whereKeyNot($exceptId))
            ->lockForUpdate()->first(['id']) !== null) {
            throw ValidationException::withMessages([$field => __('This category name is already available for this Wedding.')]);
        }
    }
}
