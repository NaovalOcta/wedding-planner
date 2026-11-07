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

        return $this->redirectToBudgetPage($request, $wedding);
    }

    public function destroy(Request $request, Wedding $wedding, BudgetCategory $budgetCategory, DeleteBudgetCategory $deleteBudgetCategory): RedirectResponse
    {
        Gate::authorize('delete', $budgetCategory);
        $deleteBudgetCategory->handle($request->user(), $budgetCategory);

        return $this->redirectToBudgetPage($request, $wedding);
    }

    private function redirectToBudgetPage(Request $request, Wedding $wedding): RedirectResponse
    {
        $index = preg_quote(route('weddings.budgets.index', $wedding), '~');
        $referer = $request->headers->get('referer', '');

        if (preg_match('~\A'.$index.'/([1-9][0-9]{0,18})(?:\?[^#]*)?\z~', $referer, $matches) === 1) {
            $budget = $wedding->budgets()->find($matches[1]);

            if ($budget && (string) $budget->getKey() === $matches[1] && $request->user()->can('view', $budget)) {
                return to_route('weddings.budgets.show', [$wedding, $budget]);
            }
        }

        return to_route('weddings.budgets.index', $wedding);
    }
}
