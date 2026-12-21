<?php

namespace App\Http\Controllers;

use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\Tasks\ParseChecklistTaskIdentifier;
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

    public function destroy(DeleteExpenseRequest $request, Wedding $wedding, Budget $budget, string $expense, DeleteExpense $deleteExpense): RedirectResponse
    {
        try {
            $expenseId = (string) (new ParseChecklistTaskIdentifier)->handle($expense);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        $this->writer($request, $wedding, function (Wedding $locked) use ($request, $budget, $expenseId, $deleteExpense): void {
            $resolved = $locked->budgets()->whereKey($budget->id)->first()?->expenses()->whereKey($expenseId)->first();
            if ($resolved === null) {
                Gate::forUser($request->user())->authorize('update', $locked);
                $deleteExpense->replay($request->user(), $locked, (int) $budget->id, $expenseId, $request->validated());

                return;
            }

            Gate::forUser($request->user())->authorize('delete', $resolved);
            $deleteExpense->handle($request->user(), $resolved, $request->validated());
        });

        return to_route('weddings.budgets.show', [$wedding, $budget]);
    }
}
