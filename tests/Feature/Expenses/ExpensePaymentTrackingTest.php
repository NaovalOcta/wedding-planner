<?php

use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

function paymentContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding, Budget::factory()->for($wedding)->create()];
}

test('invalid payment is rejected by HTTP and direct action', function (mixed $paid) {
    [$user, $wedding, $budget] = paymentContext();
    $data = ['expected_cycle' => '1', 'name' => 'Invoice', 'description' => 'Invoice',
        'amount' => '100', 'expense_date' => '2020-02-29', 'paid_amount' => $paid];
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), $data)->assertSessionHasErrors('paid_amount');
    expect(fn () => app(CreateExpense::class)->handle($user, $budget, $data))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('expenses', 0);
})->with(['-1', '101', '1.5', '1e2', '9999999999999999', 1.5]);

test('an explicit unknown payment is accepted on create and starts protected', function () {
    [$user, $wedding, $budget] = paymentContext();
    $expense = app(CreateExpense::class)->handle($user, $budget, [
        'name' => 'Invoice', 'amount' => '100', 'expense_date' => '2020-02-29', 'paid_amount' => null,
    ]);

    expect($expense->fresh()->paid_amount)->toBeNull()
        ->and($expense->fresh()->payment_history_protected)->toBeTrue();
});

test('payment requires explicit create and supports zero partial full and historical completion', function () {
    [$user, $wedding, $budget] = paymentContext();
    $data = ['expected_cycle' => '1', 'name' => 'Invoice', 'description' => 'Invoice',
        'amount' => '100', 'expense_date' => '2020-02-29'];
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), $data)->assertSessionHasErrors('paid_amount');
    foreach (['0', '25', '100'] as $paid) {
        $expense = app(CreateExpense::class)->handle($user, $budget, [...$data, 'paid_amount' => $paid]);
        expect($expense->fresh()->paid_amount)->toBe($paid);
        expect(fn () => app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => null]))->toThrow(ValidationException::class);
        app(UpdateExpense::class)->handle($user, $expense, ['notes' => 'Preserved']);
        expect($expense->fresh()->paid_amount)->toBe($paid);
    }
    $legacy = Expense::factory()->for($budget)->create(['amount' => '100']);
    app(UpdateExpense::class)->handle($user, $legacy, ['description' => 'Corrected']);
    expect($legacy->fresh()->paid_amount)->toBeNull();
    app(UpdateExpense::class)->handle($user, $legacy, ['paid_amount' => '0']);
    expect($legacy->fresh()->paid_amount)->toBe('0');
});

test('amount reductions validate the effective payment pair', function () {
    [$user, $wedding, $budget] = paymentContext();
    $expense = Expense::factory()->for($budget)->create(['amount' => '100', 'paid_amount' => '75']);
    $this->actingAs($user)->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => '50'])->assertSessionHasErrors('paid_amount');
    expect($expense->fresh()->amount)->toBe('100');
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => '50', 'paid_amount' => '25'])->assertSessionHasNoErrors();
    expect($expense->fresh()->paid_amount)->toBe('25');
});

test('payment history protection stays enabled after a paid correction reaches zero', function () {
    [$user, $wedding, $budget] = paymentContext();
    $expense = app(CreateExpense::class)->handle($user, $budget, [
        'name' => 'Supplier deposit',
        'amount' => '100',
        'paid_amount' => '25',
        'expense_date' => '2020-02-29',
    ]);

    expect($expense->payment_history_protected)->toBeTrue();
    app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '0']);

    expect($expense->fresh()->paid_amount)->toBe('0')
        ->and($expense->fresh()->payment_history_protected)->toBeTrue();
    expect(fn () => app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => null]))
        ->toThrow(ValidationException::class);
    expect(fn () => app(DeleteExpense::class)->handle($user, $expense))
        ->toThrow(ValidationException::class);

    $this->assertModelExists($expense);
});

test('the database refuses a Manual row with a canonical Vendor key before deletion can see it', function () {
    [, $wedding, $budget] = paymentContext();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    expect(fn () => Expense::factory()->for($budget)->create([
        'source' => 'manual',
        'canonical_vendor_id' => $vendor->id,
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]))->toThrow(QueryException::class);
});

test('Expense deletion refuses a Manual link to a Vendor from another Wedding', function () {
    [$user, $wedding, $budget] = paymentContext();
    $foreignVendor = WeddingVendor::factory()->create();
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'manual',
        'wedding_vendor_id' => $foreignVendor->id,
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);

    $this->actingAs($user)
        ->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), [
            'expected_cycle' => '1',
        ])
        ->assertSessionHasErrors('expense');

    $this->assertModelExists($expense);
});

test('maximum explicit payments and paid aggregates above JavaScript precision remain exact', function () {
    [$user, $wedding, $budget] = paymentContext();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Maximum invoice', 'description' => 'Maximum invoice', 'amount' => '999999999999999',
        'paid_amount' => '999999999999999', 'expense_date' => '2020-02-29',
    ])->assertSessionHasNoErrors();
    expect($budget->expenses()->sole()->paid_amount)->toBe('999999999999999');
    Expense::factory()->count(10)->for($budget)->create(['amount' => '999999999999999', 'paid_amount' => '999999999999999']);
    $summary = app(GetWeddingBudgetSummary::class)->handle($user, $wedding);
    expect($summary['total_expense'])->toBe('10999999999999989');
    expect($summary['total_paid_amount'])->toBe('10999999999999989');
    expect($summary['payment_progress_percentage'])->toBe('100.00');
    expect($summary['remaining_payment'])->toBe('0');
});
