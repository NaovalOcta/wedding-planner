<?php

use App\Actions\Budgets\CreateBudget;
use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Expenses\UpdateExpense;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('Owner of one Wedding remains a read only Member in another Wedding', function () {
    $user = User::factory()->create();
    $owned = Wedding::factory()->create();
    $joined = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($joined)->create();
    $ownedBudget = Budget::factory()->for($owned)->create(['estimated_amount' => 100]);
    $joinedBudget = Budget::factory()->for($joined)->create(['estimated_amount' => 200]);
    $this->actingAs($user)->get(route('weddings.budgets.index', $owned))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('summary.total_estimated_budget', '100')->where('permissions.create_budget', true));
    $this->get(route('weddings.budgets.index', $joined))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('summary.total_estimated_budget', '200')->where('permissions.create_budget', false));
    $this->patch(route('weddings.budgets.update', [$joined, $joinedBudget]), ['expected_cycle' => '1', 'estimated_amount' => 1])->assertForbidden();
    $this->assertModelExists($ownedBudget);
    expect($joinedBudget->fresh()->estimated_amount)->toBe('200');
});

test('Cancelled Wedding follows existing policy with Owner reads allowed and writes denied', function (string $role, bool $canRead) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => 'Cancelled']);
    WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create();
    $this->actingAs($user);
    $response = $this->get(route('weddings.budgets.index', $wedding));
    if ($canRead) {
        $response->assertInertia(fn (Assert $page) => $page->component('project/budget/budget-manage')->where('permissions.create_budget', false));
    } else {
        $response->assertForbidden();
    }
    $this->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->delete(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budget-categories.update', [$wedding, $category]), ['expected_cycle' => '1', 'name' => 'Forged'])->assertForbidden();
    $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertForbidden();
    $this->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])->assertForbidden();
    $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($budget);
    $this->assertModelExists($expense);
})->with(['owner' => ['owner', true], 'member' => ['member', false]]);

test('soft deleted Wedding is not reachable through BM bindings or direct Actions', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create();
    $wedding->delete();
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertNotFound();
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))->assertNotFound();
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 1])->assertNotFound();
    expect(fn () => app(GetWeddingBudgetSummary::class)->handle($user, $wedding))->toThrow(ModelNotFoundException::class);
    expect(fn () => app(UpdateExpense::class)->handle($user, $expense, ['amount' => 1]))->toThrow(ModelNotFoundException::class);
    $this->assertModelExists($budget);
    $this->assertModelExists($expense);
});

test('revoked Member loses reads and summary immediately', function () {
    $user = User::factory()->create();
    $budget = Budget::factory()->create();
    $membership = WeddingMember::factory()->for($user)->for($budget->wedding)->create();
    $this->actingAs($user)->get(route('weddings.budgets.index', $budget->wedding))->assertOk();
    $membership->delete();
    $this->get(route('weddings.budgets.index', $budget->wedding))->assertForbidden();
    $this->get(route('weddings.budgets.show', [$budget->wedding, $budget]))->assertForbidden();
});

test('category names with SQL syntax remain bound data and do not widen uniqueness queries', function () {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $global = BudgetCategory::factory()->create(['name' => 'Venue']);
    $this->actingAs($user)->post(route('weddings.budgets.store', $wedding), ['expected_cycle' => '1',
        'name' => 'Injection fixture', 'estimated_amount' => 100, 'custom_category_name' => "Venue' OR 1=1 --",
    ])->assertSessionHasNoErrors();
    expect($wedding->budgetCategories()->sole()->name)->toBe("Venue' OR 1=1 --");
    $this->assertModelExists($global);
});

test('Wedding row lock serializes competing inline category writes on isolated MySQL connections', function () {
    DB::rollBack();
    $defaultConnection = DB::getDefaultConnection();
    $user = null;
    $wedding = null;
    try {
        $user = User::factory()->create();
        $wedding = Wedding::factory()->create();
        WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
        DB::beginTransaction();
        Wedding::query()->whereKey($wedding->id)->lockForUpdate()->firstOrFail();
        config(['database.connections.budget_competing_write' => config('database.connections.mysql')]);
        $competing = DB::connection('budget_competing_write');
        expect($competing->getDatabaseName())->toBe('wedding_planner_testing');
        $competing->statement('SET SESSION innodb_lock_wait_timeout = 1');
        DB::setDefaultConnection('budget_competing_write');
        $payload = ['name' => 'Transport', 'estimated_amount' => 100, 'custom_category_name' => 'Transportasi'];
        try {
            app(CreateBudget::class)->handle($user, $wedding, $payload);
            test()->fail('Competing write unexpectedly passed the Wedding lock.');
        } catch (QueryException $exception) {
            expect($exception->errorInfo[1])->toBe(1205);
        }
        expect(BudgetCategory::query()->where('wedding_id', $wedding->id)->count())->toBe(0);
        DB::setDefaultConnection($defaultConnection);
        app(CreateBudget::class)->handle($user, $wedding, $payload);
        DB::commit();
        DB::setDefaultConnection('budget_competing_write');
        expect(fn () => app(CreateBudget::class)->handle($user, $wedding, $payload))
            ->toThrow(ValidationException::class);
        expect(Budget::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
        expect(BudgetCategory::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
    } finally {
        DB::setDefaultConnection($defaultConnection);
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::purge('budget_competing_write');
        if ($wedding !== null) {
            DB::table('budgets')->where('wedding_id', $wedding->id)->delete();
            DB::table('budget_categories')->where('wedding_id', $wedding->id)->delete();
            DB::table('wedding_members')->where('wedding_id', $wedding->id)->delete();
            DB::table('weddings')->where('id', $wedding->id)->delete();
        }
        if ($user !== null) {
            DB::table('users')->where('id', $user->id)->delete();
        }
        DB::beginTransaction();
    }
});
