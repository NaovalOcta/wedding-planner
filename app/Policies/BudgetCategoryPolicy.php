<?php

namespace App\Policies;

use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;

class BudgetCategoryPolicy
{
    public function __construct(private WeddingPolicy $weddingPolicy) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->view($user, $wedding);
    }

    public function view(User $user, BudgetCategory $category, Wedding $wedding): bool
    {
        return ($category->wedding_id === null || $category->wedding_id === $wedding->id) && $this->weddingPolicy->view($user, $wedding);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->update($user, $wedding);
    }

    public function update(User $user, BudgetCategory $category): bool
    {
        return $category->wedding_id !== null && $category->wedding !== null && $this->weddingPolicy->update($user, $category->wedding);
    }

    public function delete(User $user, BudgetCategory $category): bool
    {
        return $this->update($user, $category);
    }
}
