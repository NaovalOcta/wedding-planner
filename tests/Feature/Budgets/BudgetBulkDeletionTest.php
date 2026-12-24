<?php

use App\Actions\Budgets\DeleteBudgets;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

function budgetBulkContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('atomic bulk deletion refuses every selected Budget with an Expense reference', function (int $count) {
    [$user, $wedding] = budgetBulkContext();
    $budgets = Budget::factory()->count($count)->for($wedding)->has(Expense::factory())->create();
    $survivor = Budget::factory()->for($wedding)->has(Expense::factory())->create();
    $categories = $budgets->pluck('budget_category_id')->all();
    $this->actingAs($user)->delete(route('weddings.budgets.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'budget_ids' => $budgets->map(fn ($b) => (string) $b->id)->all(),
    ])->assertSessionHasErrors('budget_ids');
    expect($wedding->budgets()->count())->toBe($count + 1);
    $this->assertDatabaseCount('expenses', $count + 1);
    $this->assertModelExists($survivor);
    foreach ($categories as $id) {
        $this->assertDatabaseHas('budget_categories', ['id' => $id]);
    }
})->with([1, 3, 50]);

test('bulk deletion removes unreferenced Budgets atomically and retains the other aggregates', function () {
    [$user, $wedding] = budgetBulkContext();
    $budgets = Budget::factory()->count(3)->for($wedding)->create();
    $survivor = Budget::factory()->for($wedding)->has(Expense::factory())->create();

    $this->actingAs($user)->delete(route('weddings.budgets.bulk-destroy', $wedding), [
        'expected_cycle' => '1',
        'budget_ids' => $budgets->map(fn (Budget $budget): string => (string) $budget->id)->all(),
    ])->assertRedirect(route('weddings.budgets.index', $wedding));

    $this->assertDatabaseCount('budgets', 1);
    $this->assertDatabaseCount('expenses', 1);
    $this->assertModelExists($survivor);
});

test('single Budget deletion refuses a reference from a Vendor without an Expense', function () {
    [$user, $wedding] = budgetBulkContext();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_id' => $budget->id,
    ]);

    $this->actingAs($user)->delete(route('weddings.budgets.destroy', [$wedding, $budget]), [
        'expected_cycle' => '1',
    ])->assertSessionHasErrors('budget_ids');

    $this->assertModelExists($budget);
    $this->assertModelExists($vendor);
    $this->assertDatabaseCount('expenses', 0);
});

test('invalid bulk selection deletes nothing', function (array $ids) {
    [$user, $wedding] = budgetBulkContext();
    $budget = Budget::factory()->for($wedding)->create();
    $this->actingAs($user)->delete(route('weddings.budgets.bulk-destroy', $wedding), ['expected_cycle' => '1', 'budget_ids' => $ids])->assertSessionHasErrors();
    $this->assertModelExists($budget);
})->with([[[]], [['1', '1']], [[1]], [['01']], [['1e2']], [['9223372036854775808']], [array_fill(0, 51, '1')], [['999999999']]]);

test('foreign bulk target aborts all and mid deletion failure rolls back children', function () {
    [$user, $wedding] = budgetBulkContext();
    $budgets = Budget::factory()->count(2)->for($wedding)->create();
    $foreign = Budget::factory()->create();
    $this->actingAs($user)->delete(route('weddings.budgets.bulk-destroy', $wedding), ['expected_cycle' => '1', 'budget_ids' => [(string) $budgets[0]->id, (string) $foreign->id]])->assertSessionHasErrors('budget_ids');
    Budget::deleting(function (Budget $budget) use ($budgets): void {
        if ($budget->id === $budgets[1]->id) {
            throw new RuntimeException('Forced failure');
        }
    });
    try {
        expect(fn () => app(DeleteBudgets::class)->handle($user, $wedding, $budgets->map(fn ($b) => (string) $b->id)->all()))->toThrow(RuntimeException::class);
        expect($wedding->budgets()->count())->toBe(2);
        $this->assertDatabaseCount('expenses', 0);
    } finally {
        Budget::flushEventListeners();
    }
});

test('bulk deletion respects membership lifecycle and direct action authorization', function (string $role, bool $cancelled) {
    [$owner, $wedding] = budgetBulkContext();
    $budget = Budget::factory()->for($wedding)->create();
    $user = $role === 'owner' ? $owner : User::factory()->create();
    if ($role === 'member') {
        WeddingMember::factory()->for($user)->for($wedding)->create();
    }
    if ($cancelled) {
        $wedding->update(['status' => 'Cancelled']);
    }
    $this->actingAs($user)->delete(route('weddings.budgets.bulk-destroy', $wedding), ['expected_cycle' => '1', 'budget_ids' => [(string) $budget->id]])->assertForbidden();
    expect(fn () => app(DeleteBudgets::class)->handle($user, $wedding, [(string) $budget->id]))->toThrow(AuthorizationException::class);
    $this->assertModelExists($budget);
})->with([['member', false], ['unrelated', false], ['owner', true], ['member', true]]);

test('direct bulk rejects malformed input and supports an exact large identifier', function () {
    [$user, $wedding] = budgetBulkContext();
    $budget = Budget::factory()->for($wedding)->create(['id' => '9007199254740993']);
    foreach ([[], ['1', '1'], [1], ['id' => '1']] as $ids) {
        expect(fn () => app(DeleteBudgets::class)->handle($user, $wedding, $ids))->toThrow(ValidationException::class);
    }
    app(DeleteBudgets::class)->handle($user, $wedding, ['9007199254740993']);
    $this->assertModelMissing($budget);
});
