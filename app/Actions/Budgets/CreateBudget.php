<?php

namespace App\Actions\Budgets;

use App\Actions\BudgetCategories\CreateBudgetCategory;
use App\Concerns\BudgetValidationRules;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateBudget
{
    use BudgetValidationRules;

    public function __construct(private CreateBudgetCategory $createBudgetCategory) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, array $data): Budget
    {
        return DB::transaction(function () use ($user, $wedding, $data): Budget {
            $currentWedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::forUser($user)->authorize('update', $currentWedding);
            $data = Validator::make($this->trimFinancialStrings($data, ['name', 'custom_category_name']),
                $this->budgetRules($currentWedding, false))->validate();
            if (isset($data['custom_category_name'])) {
                $category = $this->createBudgetCategory->handle($user, $currentWedding, (string) $data['custom_category_name']);
            } else {
                $category = BudgetCategory::availableFor($currentWedding)->lockForUpdate()
                    ->find($data['budget_category_id']);
                if ($category === null) {
                    throw ValidationException::withMessages(['budget_category_id' => __('The selected category is unavailable for this Wedding.')]);
                }
            }
            $currentBudget = new Budget;
            $currentBudget->wedding()->associate($currentWedding);
            $currentBudget->fill(Arr::only($data, ['name', 'estimated_amount', 'notes']));
            $currentBudget->budgetCategory()->associate($category);
            $currentBudget->currency = 'idr';
            $currentBudget->save();

            return $currentBudget;
        });
    }
}
