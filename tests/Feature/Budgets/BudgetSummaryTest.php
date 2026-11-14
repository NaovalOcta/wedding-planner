<?php

use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding} */
function summaryOwnerContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding];
}

test('empty Wedding summary returns exact zero amounts', function () {
    [$user, $wedding] = summaryOwnerContext();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding))->toBe([
        'total_estimated_budget' => '0', 'total_expense' => '0', 'remaining_budget' => '0',
        'is_over_budget' => false, 'currency' => 'idr',
        'known_paid_amount' => '0', 'unknown_payment_expenses_count' => 0, 'payment_data_complete' => true,
        'total_paid_amount' => '0', 'remaining_payment' => '0', 'budget_utilization_percentage' => null, 'payment_progress_percentage' => null,
    ]);
});

test('Wedding summary counts each estimate once includes all payment values and excludes other Weddings', function () {
    [$user, $wedding] = summaryOwnerContext();
    $global = BudgetCategory::factory()->create();
    $first = Budget::factory()->for($wedding)->for($global)->create(['estimated_amount' => 100000000]);
    Expense::factory()->for($first)->create(['amount' => 40000000, 'payment_status' => null]);
    Expense::factory()->for($first)->create(['amount' => 45000000, 'payment_status' => 'legacy-unpaid']);
    Expense::factory()->for($first)->create(['amount' => 30000000, 'payment_status' => 'legacy-paid']);
    Budget::factory()->for($wedding)->create(['estimated_amount' => 5000000]);
    $foreign = Budget::factory()->for($global)->create(['estimated_amount' => 999999999]);
    Expense::factory()->for($foreign)->create(['amount' => 999999999]);

    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('summary.total_estimated_budget', '105000000')
        ->where('summary.total_expense', '115000000')->where('summary.remaining_budget', '-10000000')
        ->where('summary.is_over_budget', true)->where('summary.currency', 'idr'));
});

test('remaining is positive zero or negative based on exact totals', function (int $expenseAmount, string $remaining, bool $over) {
    [$user, $wedding] = summaryOwnerContext();
    $budget = Budget::factory()->for($wedding)->create(['estimated_amount' => 100]);
    Expense::factory()->for($budget)->create(['amount' => $expenseAmount]);
    $summary = app(GetWeddingBudgetSummary::class)->handle($user, $wedding);
    expect($summary['remaining_budget'])->toBe($remaining);
    expect($summary['is_over_budget'])->toBe($over);
})->with(['positive' => [50, '50', false], 'zero' => [100, '0', false], 'negative' => [150, '-50', true]]);

test('aggregate money above JavaScript safe integer remains exact strings in Wedding and Budget props', function () {
    [$user, $wedding] = summaryOwnerContext();
    $budgets = Budget::factory()->count(10)->for($wedding)->create(['estimated_amount' => '999999999999999']);
    $first = $budgets->first();
    Expense::factory()->count(11)->for($first)->create(['amount' => '999999999999999']);
    $this->actingAs($user)->get(route('weddings.budgets.index', $wedding))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('summary.total_estimated_budget', '9999999999999990')
        ->where('summary.total_expense', '10999999999999989')->where('summary.remaining_budget', '-999999999999999'));
    $this->get(route('weddings.budgets.show', [$wedding, $first]))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('budget.total_expense', '10999999999999989')
        ->where('budget.remaining_budget', '-9999999999999990')->where('budget.is_over_budget', true));
});

test('summary preserves used categories and refreshes after explicit Budget deletion', function () {
    [$user, $wedding] = summaryOwnerContext();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create(['estimated_amount' => 100]);
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'paid_amount' => '0', 'vendor_name' => 'Vendor', 'amount' => 80, 'expense_date' => '2027-01-15', 'description' => 'Service invoice',
    ])->assertSessionHasNoErrors();
    $expense = $budget->expenses()->sole();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['total_expense'])->toBe('80');
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 150])->assertSessionHasNoErrors();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['remaining_budget'])->toBe('-50');
    $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])->assertSessionHasNoErrors();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['total_expense'])->toBe('0');
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'estimated_amount' => 200])->assertSessionHasNoErrors();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['remaining_budget'])->toBe('200');
    Expense::factory()->for($budget)->create(['amount' => 100]);
    $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertSessionHasErrors('budget_category');
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['remaining_budget'])->toBe('100');
    $this->assertModelExists($budget);
    $this->delete(route('weddings.budgets.destroy', [$wedding, $budget]), ['expected_cycle' => '1'])->assertSessionHasNoErrors();
    $this->delete(route('weddings.budget-categories.destroy', [$wedding, $category]), ['expected_cycle' => '1'])->assertSessionHasNoErrors();
    expect(app(GetWeddingBudgetSummary::class)->handle($user, $wedding)['remaining_budget'])->toBe('0');
    $this->assertModelMissing($budget);
});

test('Budget index query count stays bounded as Budgets categories and Expenses grow', function () {
    [$user, $wedding] = summaryOwnerContext();
    Budget::factory()->for($wedding)->create();
    $this->actingAs($user);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('weddings.budgets.index', $wedding))->assertOk();
    $baselineCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    foreach (range(1, 8) as $index) {
        $category = BudgetCategory::factory()->custom($wedding)->create();
        $budget = Budget::factory()->for($wedding)->for($category)->create();
        Expense::factory()->count(2)->for($budget)->create();
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('weddings.budgets.index', $wedding))->assertOk();
    $expandedCount = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($expandedCount)->toBeLessThanOrEqual($baselineCount);
});

test('summary Action denies unrelated accounts', function () {
    [$user, $wedding] = summaryOwnerContext();
    $foreign = User::factory()->create();
    expect(fn () => app(GetWeddingBudgetSummary::class)->handle($foreign, $wedding))
        ->toThrow(AuthorizationException::class);
});

test('Wedding payment summary stays authoritative through unknown completion and deletion', function () {
    [$user, $wedding] = summaryOwnerContext();
    $first = Budget::factory()->for($wedding)->create(['estimated_amount' => '1000']);
    $second = Budget::factory()->for($wedding)->create(['estimated_amount' => '2000']);
    Expense::factory()->for($first)->create(['amount' => '400', 'paid_amount' => '100']);
    Expense::factory()->for($first)->create(['amount' => '600', 'paid_amount' => '600']);
    Expense::factory()->for($second)->create(['amount' => '500', 'paid_amount' => '0']);
    Expense::factory()->create(['amount' => '999999999999999', 'paid_amount' => '999999999999999']);
    $get = app(GetWeddingBudgetSummary::class);
    $summary = $get->handle($user, $wedding);
    expect($summary['total_estimated_budget'])->toBe('3000');
    expect($summary['total_expense'])->toBe('1500');
    expect($summary['total_paid_amount'])->toBe('700');
    expect($summary['remaining_payment'])->toBe('800');
    expect($summary['budget_utilization_percentage'])->toBe('50.00');
    expect($summary['payment_progress_percentage'])->toBe('46.67');
    $unknown = Expense::factory()->for($first)->create(['amount' => '0', 'paid_amount' => null]);
    $summary = $get->handle($user, $wedding);
    expect($summary['payment_data_complete'])->toBeFalse();
    expect($summary['known_paid_amount'])->toBe('700');
    expect($summary['total_paid_amount'])->toBeNull();
    expect($summary['remaining_payment'])->toBeNull();
    expect($summary['payment_progress_percentage'])->toBeNull();
    $this->actingAs($user)->getJson(route('weddings.budgets.show', [$wedding, $first]))->assertJsonPath('budget.payment_data_complete', false);
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $first, $unknown]), ['expected_cycle' => '1', 'paid_amount' => '0'])->assertSessionHasNoErrors();
    expect($get->handle($user, $wedding)['payment_progress_percentage'])->toBe('46.67');
    $this->delete(route('weddings.budgets.bulk-destroy', $wedding), ['expected_cycle' => '1', 'budget_ids' => [(string) $first->id]])->assertSessionHasNoErrors();
    expect($get->handle($user, $wedding)['total_paid_amount'])->toBe('0');
    expect($get->handle($user, $wedding)['total_expense'])->toBe('500');
});
