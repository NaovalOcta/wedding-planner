<?php

namespace App\Http\Controllers;

use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\BudgetCategories\UpdateBudgetCategory;
use App\Http\Requests\BudgetCategories\UpdateBudgetCategoryRequest;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BudgetCategoryController extends Controller
{
    public function update(UpdateBudgetCategoryRequest $request, Wedding $wedding, BudgetCategory $budgetCategory, UpdateBudgetCategory $updateBudgetCategory): RedirectResponse
    {
        $updateBudgetCategory->handle($request->user(), $budgetCategory, $request->validated());

        return to_route('weddings.budgets.index', $wedding);
    }

    public function destroy(Request $request, Wedding $wedding, BudgetCategory $budgetCategory, DeleteBudgetCategory $deleteBudgetCategory): RedirectResponse
    {
        Gate::authorize('delete', $budgetCategory);
        $deleteBudgetCategory->handle($request->user(), $budgetCategory);

        return to_route('weddings.budgets.index', $wedding);
    }
}
