<?php

namespace App\Actions\BudgetCategories;

use App\Concerns\BudgetCategoryValidationRules;
use App\Concerns\FinancialValidationRules;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateBudgetCategory
{
    use BudgetCategoryValidationRules;
    use FinancialValidationRules;

    /** @param array<string, mixed> $data */
    public function handle(User $user, BudgetCategory $category, array $data): BudgetCategory
    {
        return DB::transaction(function () use ($user, $category, $data): BudgetCategory {
            $persisted = BudgetCategory::query()->findOrFail($category->id);
            Gate::forUser($user)->authorize('update', $persisted);
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            $current = $wedding->budgetCategories()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('update', $current);
            $data = Validator::make($this->trimFinancialStrings($data, ['name']),
                ['name' => $this->categoryNameRules(), ...$this->financialAuthorityRules()])->validate();
            $this->ensureCategoryNameAvailable($wedding, (string) $data['name'], $current->id);
            try {
                $current->update(['name' => $data['name']]);
            } catch (UniqueConstraintViolationException $exception) {
                throw ValidationException::withMessages(['name' => __('This category name is already available for this Wedding.')]);
            }

            return $current;
        });
    }
}
