<?php

use App\Actions\Budgets\UpdateBudget;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

test('Budget and category policies enforce contextual Owner Member and unrelated permissions', function (string $role, bool $read, bool $write) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    if ($role !== 'unrelated') {
        WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    }
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $global = BudgetCategory::factory()->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $gate = Gate::forUser($user);
    expect($gate->allows('viewAny', [Budget::class, $wedding]))->toBe($read);
    expect($gate->allows('view', $budget))->toBe($read);
    expect($gate->allows('create', [Budget::class, $wedding]))->toBe($write);
    expect($gate->allows('update', $budget))->toBe($write);
    expect($gate->allows('delete', $budget))->toBe($write);
    expect($gate->allows('viewAny', [BudgetCategory::class, $wedding]))->toBe($read);
    expect($gate->allows('view', [$global, $wedding]))->toBe($read);
    expect($gate->allows('view', [$category, $wedding]))->toBe($read);
    expect($gate->allows('create', [BudgetCategory::class, $wedding]))->toBe($write);
    expect($gate->allows('update', $category))->toBe($write);
    expect($gate->allows('delete', $category))->toBe($write);
    expect($gate->allows('update', $global))->toBeFalse();
    expect($gate->allows('delete', $global))->toBeFalse();
})->with(['owner' => ['owner', true, true], 'member' => ['member', true, false], 'unrelated' => ['unrelated', false, false]]);

test('Member can read Budget props but every Budget and category mutation is denied', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('permissions.create_budget', false));
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('budget.permissions.update', false));
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1', 'role' => 'owner'])->assertForbidden();
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertForbidden();
    $this->delete(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertForbidden();
    $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($budget);
    $this->assertModelExists($category);
});

test('Unrelated users are denied Budget reads and writes', function () {
    $user = User::factory()->create();
    $budget = Budget::factory()->create();
    $this->actingAs($user)->get(route('weddings.budgets.index', $budget->wedding))->assertForbidden();
    $this->get(route('weddings.budgets.show', [$budget->wedding, $budget]))->assertForbidden();
    $this->post(route('weddings.budgets.store', $budget->wedding), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budgets.update', [$budget->wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->delete(route('weddings.budgets.destroy', [$budget->wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($budget);
});

test('Nested bindings reject a foreign Budget or category before mutation', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $foreign = Budget::factory()->create();
    $foreignCategory = BudgetCategory::factory()->custom($foreign->wedding)->create();
    $global = BudgetCategory::factory()->create();
    $this->actingAs($user);
    $this->get(route('weddings.budgets.show', [$wedding, $foreign]))->assertNotFound();
    $this->patch(route('weddings.budgets.update', [$wedding, $foreign]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertNotFound();
    $this->delete(route('weddings.budgets.destroy', [$wedding, $foreign]), ['expected_cycle' => '1'])->assertNotFound();
    foreach ([$foreignCategory, $global] as $category) {
        $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertNotFound();
        $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertNotFound();
        $this->assertModelExists($category);
    }
    $this->assertModelExists($foreign);
});

test('Budget Actions reauthorize revoked membership against the persisted Wedding', function () {
    $user = User::factory()->create();
    $budget = Budget::factory()->create();
    $membership = WeddingMember::factory()->owner()->for($user)->for($budget->wedding)->create();
    $budget->load('wedding');
    $membership->delete();
    expect(fn () => app(UpdateBudget::class)->handle($user, $budget, ['name' => 'Forged']))
        ->toThrow(AuthorizationException::class);
    expect($budget->fresh()->name)->toBe($budget->name);
});

test('Budget routes redirect guests to login', function () {
    $budget = Budget::factory()->create();
    $this->get(route('weddings.budgets.index', $budget->wedding))->assertRedirect(route('login.owner'));
    $this->post(route('weddings.budgets.store', $budget->wedding), ['expected_cycle' => '1'])->assertRedirect(route('login.owner'));
});
