<?php

namespace App\Http\Controllers;

use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\BudgetCategories\UpdateBudgetCategory;
use App\Actions\WeddingVendors\ResolveWeddingVendorIndexContext;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\BudgetCategories\DeleteBudgetCategoryRequest;
use App\Http\Requests\BudgetCategories\UpdateBudgetCategoryRequest;
use App\Models\BudgetCategory;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BudgetCategoryController extends Controller
{
    use LocksWeddingCycle;

    public function update(UpdateBudgetCategoryRequest $request, Wedding $wedding, BudgetCategory $budgetCategory, UpdateBudgetCategory $updateBudgetCategory): RedirectResponse
    {
        try {
            $this->writer($request, $wedding, fn () => $updateBudgetCategory->handle($request->user(), $budgetCategory, $request->validated()));
        } catch (ValidationException $exception) {
            $this->redirectVendorValidation($request, $wedding, $exception);
        }

        return $this->redirectToBudgetPage($request, $wedding);
    }

    public function destroy(DeleteBudgetCategoryRequest $request, Wedding $wedding, BudgetCategory $budgetCategory, DeleteBudgetCategory $deleteBudgetCategory): RedirectResponse
    {
        Gate::authorize('delete', $budgetCategory);
        try {
            $this->writer($request, $wedding, fn () => $deleteBudgetCategory->handle($request->user(), $budgetCategory));
        } catch (ValidationException $exception) {
            $this->redirectVendorValidation($request, $wedding, $exception);
        }

        return $this->redirectToBudgetPage($request, $wedding);
    }

    private function redirectToBudgetPage(Request $request, Wedding $wedding): RedirectResponse
    {
        $vendor = app(ResolveWeddingVendorIndexContext::class)->categoryReturn($request, $wedding);
        if ($vendor !== null) {
            return $vendor;
        }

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

    private function redirectVendorValidation(Request $request, Wedding $wedding, ValidationException $exception): never
    {
        $vendor = app(ResolveWeddingVendorIndexContext::class)->categoryReturn($request, $wedding);
        if ($vendor !== null) {
            $exception->errorBag('budgetCategory')->redirectTo($vendor->getTargetUrl());
        }

        throw $exception;
    }
}
