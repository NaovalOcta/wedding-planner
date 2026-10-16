<?php

namespace App\Policies;

use App\Models\Budget;
use App\Models\User;
use App\Models\Wedding;

class BudgetPolicy
{
    public function __construct(private WeddingPolicy $weddingPolicy) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->view($user, $wedding);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->update($user, $wedding);
    }

    public function view(User $user, Budget $budget): bool
    {
        return $budget->wedding !== null && $this->weddingPolicy->view($user, $budget->wedding);
    }

    public function update(User $user, Budget $budget): bool
    {
        return $budget->wedding !== null && $this->weddingPolicy->update($user, $budget->wedding);
    }

    public function delete(User $user, Budget $budget): bool
    {
        return $this->update($user, $budget);
    }
}
