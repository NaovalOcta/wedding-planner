<?php

namespace App\Http\Controllers;

use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Concerns\LocksWeddingCycle;
use App\Http\Requests\Expenses\DeleteExpenseRequest;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Http\Requests\Expenses\UpdateExpenseRequest;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ExpenseController extends Controller
{
    use LocksWeddingCycle;

    public function store(StoreExpenseRequest $request, Wedding $wedding, Budget $budget, CreateExpense $createExpense): RedirectResponse
    {
        $this->writer($request, $wedding, fn () => $createExpense->handle($request->user(), $budget, $request->validated()));

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function update(UpdateExpenseRequest $request, Wedding $wedding, Budget $budget, Expense $expense, UpdateExpense $updateExpense): RedirectResponse
    {
        $this->writer($request, $wedding, fn () => $updateExpense->handle($request->user(), $expense, $request->validated()));

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }

    public function destroy(DeleteExpenseRequest $request, Wedding $wedding, Budget $budget, Expense $expense, DeleteExpense $deleteExpense): RedirectResponse
    {
        Gate::authorize('delete', $expense);
        $this->writer($request, $wedding, fn () => $deleteExpense->handle($request->user(), $expense));

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }
}
