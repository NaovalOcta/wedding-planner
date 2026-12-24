<?php

namespace App\Policies;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function __construct(private BudgetPolicy $budgetPolicy) {}

    public function viewAny(User $user, Budget $budget): bool
    {
        return $this->budgetPolicy->view($user, $budget);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $expense->budget !== null && $this->budgetPolicy->view($user, $expense->budget);
    }

    public function create(User $user, Budget $budget): bool
    {
        return $this->budgetPolicy->update($user, $budget);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $expense->budget !== null && $this->budgetPolicy->update($user, $expense->budget);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }
}
