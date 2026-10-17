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
use LogicException;

class CreateBudgetCategory
{
    use BudgetCategoryValidationRules;
    use FinancialValidationRules;

    /** Create a shared category inside its enclosing Budget or WeddingVendor transaction. */
    public function handle(User $user, Wedding $wedding, string $name): BudgetCategory
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Inline category creation requires a Budget or WeddingVendor transaction.');
        }
        $currentWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('create', [BudgetCategory::class, $currentWedding]);
        $data = Validator::make($this->trimFinancialStrings(['custom_category_name' => $name], ['custom_category_name']),
            ['custom_category_name' => $this->categoryNameRules()])->validate();
        $name = (string) $data['custom_category_name'];
        $this->ensureCategoryNameAvailable($currentWedding, $name, field: 'custom_category_name');
        try {
            return $currentWedding->budgetCategories()->create(['name' => $name]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['custom_category_name' => __('This category name is already available for this Wedding.')]);
        }
    }
}
