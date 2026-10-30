<?php

use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Inertia\Testing\AssertableInertia as Assert;

test('budget pages resolve with authorized wedding context and exact financial presentation', function (string $role) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => $role]);
    $budget = Budget::factory()->for($wedding)->create(['estimated_amount' => '0', 'notes' => null]);
    Expense::factory()->for($budget)->create(['amount' => '999999999999999', 'expense_date' => '2027-01-15']);

    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('budgets/index', true)
            ->where('wedding.id', $wedding->id)->where('wedding.wedding_name', $wedding->wedding_name)
            ->where('weddingId', $wedding->id)->where('budgets.0.id', $budget->id)
            ->where('budgets.0.estimated_amount', '0')->where('summary.remaining_budget', '-999999999999999')
            ->where('permissions.create_budget', $role === 'owner'));
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))
        ->assertInertia(fn (Assert $page) => $page->component('budgets/show', true)
            ->where('wedding.id', $wedding->id)->where('weddingId', $wedding->id)
            ->where('budget.remaining_budget', '-999999999999999')->where('budget.is_over_budget', true)
            ->where('budget.permissions.update', $role === 'owner')->where('permissions.create_expense', $role === 'owner')
            ->where('expenses.0.amount', '999999999999999')->where('expenses.0.expense_date', '2027-01-15')
            ->missing('vendorSelector'));
})->with(['owner', 'member']);

test('budget index presents empty and large aggregate collections as exact strings', function (int $count, string $total) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->create(['user_id' => $user->id, 'wedding_id' => $wedding->id, 'role' => 'owner']);
    Budget::factory()->for($wedding)->count($count)->create(['estimated_amount' => '999999999999999']);

    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))
        ->assertInertia(fn (Assert $page) => $page->component('budgets/index', true)
            ->has('budgets', $count)->where('summary.total_estimated_budget', $total)
            ->where('summary.total_expense', '0')->where('summary.remaining_budget', $total));
})->with([[0, '0'], [10, '9999999999999990']]);
