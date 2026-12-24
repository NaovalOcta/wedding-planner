<?php

use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\UpdateBudget;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding, BudgetCategory} */
function budgetOwnerContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding, BudgetCategory::factory()->create()];
}

test('Owner creates reads updates and deletes an unreferenced Budget without cascading Expense data', function () {
    [$user, $wedding, $category] = budgetOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => '  Venue rental  ', 'estimated_amount' => '999999999999999',
        'budget_category_id' => $category->id, 'notes' => 'Preserve',
    ])->assertSessionHasNoErrors();
    $budget = $wedding->budgets()->sole();
    expect($budget->name)->toBe('Venue rental');
    expect($budget->currency)->toBe('idr');

    $this->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->has('budgets', 1)->where('budgets.0.estimated_amount', '999999999999999'));
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('budget.id', (string) $budget->id));
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'name' => 'Updated'])
        ->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
    expect($budget->fresh()->notes)->toBe('Preserve');
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'notes' => null, 'estimated_amount' => 0])->assertSessionHasNoErrors();
    expect($budget->fresh()->notes)->toBeNull();
    expect($budget->fresh()->estimated_amount)->toBe('0');
    $expense = Expense::factory()->for($budget)->create([
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $this->delete(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])
        ->assertSessionHasErrors('budget_ids');
    $this->assertModelExists($budget);
    $this->assertModelExists($expense);
    $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])
        ->assertSessionHasNoErrors();
    $this->delete(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])
        ->assertRedirect(route('weddings.budgets.index', $wedding));
    $this->assertModelMissing($budget);
    $this->assertModelMissing($expense);
    $this->assertModelExists($category);
});

test('Budget input requires a name amount and exactly one available category selector', function () {
    [$user, $wedding] = budgetOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1'])
        ->assertSessionHasErrors(['name', 'estimated_amount', 'budget_category_id', 'custom_category_name']);
    $this->assertDatabaseCount('budgets', 0);
});

test('Budget rejects invalid exact integer amounts', function (mixed $amount) {
    [$user, $wedding, $category] = budgetOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => $amount, 'budget_category_id' => $category->id,
    ])->assertSessionHasErrors('estimated_amount');
    $this->assertDatabaseCount('budgets', 0);
})->with(['negative' => [-1], 'fraction' => ['1.2'], 'scientific' => ['1e5'],
    'float' => [1.0], 'out of range' => ['1000000000000000'], 'array' => [[]], 'missing amount' => [null]]);

test('Budget rejects client controlled financial authority fields', function (string $field) {
    [$user, $wedding, $category] = budgetOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => 100, 'budget_category_id' => $category->id, $field => 'forged',
    ])->assertSessionHasErrors($field);
    $this->assertDatabaseCount('budgets', 0);
})->with(['wedding_id', 'user_id', 'owner_id', 'member_id', 'role', 'currency', 'is_system', 'type', 'category_scope_id']);

test('Budget rejects foreign nonexistent and ambiguous category selection', function () {
    [$user, $wedding, $global] = budgetOwnerContext();
    $foreign = BudgetCategory::factory()->custom(Wedding::factory()->create())->create();
    $this->actingAs($user);
    foreach ([$foreign->id, 99999999] as $id) {
        $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
            'name' => 'Venue', 'estimated_amount' => 100, 'budget_category_id' => $id,
        ])->assertSessionHasErrors('budget_category_id');
    }
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Venue', 'estimated_amount' => 100, 'budget_category_id' => $global->id, 'custom_category_name' => 'Transport',
    ])->assertSessionHasErrors(['budget_category_id', 'custom_category_name']);
    $this->assertDatabaseCount('budgets', 0);
});

test('Budget persistence failure rolls back the newly created inline category', function () {
    [$user, $wedding] = budgetOwnerContext();
    $event = 'eloquent.creating: '.Budget::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Injected persistence failure');
    });
    try {
        $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
            'name' => 'Venue', 'estimated_amount' => 100, 'custom_category_name' => 'Transport',
        ])->assertServerError();
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('budgets', 0);
    expect($wedding->budgetCategories()->count())->toBe(0);
});

test('Budget Actions independently reject invalid input', function () {
    [$user, $wedding, $category] = budgetOwnerContext();
    expect(fn () => app(CreateBudget::class)->handle($user, $wedding, [
        'name' => 'Venue', 'estimated_amount' => '-1', 'budget_category_id' => $category->id,
    ]))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('budgets', 0);
});

test('a name only Budget update preserves a category changed after parent discovery', function () {
    [$user, $wedding, $originalCategory] = budgetOwnerContext();
    $budget = Budget::factory()->for($wedding)->for($originalCategory)->create();
    $replacement = BudgetCategory::factory()->custom($wedding)->create();
    $changed = false;
    $event = 'eloquent.retrieved: '.Budget::class;
    Event::listen($event, function (Budget $retrieved) use ($budget, $replacement, &$changed): void {
        if (! $changed && $retrieved->id === $budget->id) {
            $changed = true;
            Budget::query()->whereKey($budget->id)->update(['budget_category_id' => $replacement->id]);
        }
    });

    try {
        app(UpdateBudget::class)->handle($user, $budget, ['name' => 'Renamed']);
    } finally {
        Event::forget($event);
    }

    expect($changed)->toBeTrue();
    $this->assertDatabaseHas('budgets', [
        'id' => $budget->id, 'name' => 'Renamed', 'budget_category_id' => $replacement->id,
    ]);
});
