<?php

use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @return array{User, Budget} */
function vendorExpenseContext(): array
{
    $user = User::factory()->create();
    $budget = Budget::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($budget->wedding)->create();

    return [$user, $budget];
}

test('Expense accepts no Vendor manual name or same Wedding selection without automatic matching', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create(['vendor_name' => 'Historical name', 'booking_status' => 'cancelled']);
    $base = ['paid_amount' => '0', 'amount' => '999999999999999', 'expense_date' => '2027-01-15', 'description' => 'Service invoice'];
    $create = app(CreateExpense::class);

    $none = $create->handle($user, $budget, $base);
    $manual = $create->handle($user, $budget, [...$base, 'vendor_name' => 'Historical name']);
    $selected = $create->handle($user, $budget, [...$base, 'wedding_vendor_id' => $vendor->id]);

    expect($none->vendor_name)->toBeNull();
    expect($none->wedding_vendor_id)->toBeNull();
    expect($manual->wedding_vendor_id)->toBeNull();
    expect($selected->wedding_vendor_id)->toBe($vendor->id);
    expect($selected->vendor_name)->toBe('Historical name');
    expect($selected->amount)->toBe('999999999999999');
    $this->assertDatabaseCount('wedding_vendors', 1);
    $this->assertDatabaseCount('budgets', 1);
    $this->assertDatabaseCount('expenses', 3);
});

test('Expense snapshot follows the complete relink detach and manual PATCH contract', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create(['vendor_name' => 'Original']);
    $other = WeddingVendor::factory()->for($budget->wedding)->create(['vendor_name' => 'Other']);
    $expense = app(CreateExpense::class)->handle($user, $budget, ['paid_amount' => '0', 'amount' => 50, 'expense_date' => '2027-01-15', 'description' => 'Invoice', 'wedding_vendor_id' => $vendor->id]);
    app(UpdateWeddingVendor::class)->handle($user, $vendor, ['vendor_name' => 'Renamed', 'agreed_price' => 900, 'booking_status' => 'booked']);
    $update = app(UpdateExpense::class);

    $expense = $update->handle($user, $expense, ['amount' => 100]);
    expect($expense->vendor_name)->toBe('Original');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => $vendor->id]);
    expect($expense->vendor_name)->toBe('Original');
    expect(fn () => $update->handle($user, $expense, ['vendor_name' => 'Forged']))->toThrow(ValidationException::class);
    expect(fn () => $update->handle($user, $expense, ['wedding_vendor_id' => $vendor->id, 'vendor_name' => null]))->toThrow(ValidationException::class);
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => $other->id]);
    expect($expense->vendor_name)->toBe('Other');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => null]);
    expect($expense->vendor_name)->toBe('Other');
    $expense = $update->handle($user, $expense, ['vendor_name' => 'Manual']);
    expect($expense->vendor_name)->toBe('Manual');
    $expense = $update->handle($user, $expense, ['vendor_name' => null]);
    expect($expense->vendor_name)->toBeNull();
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => $other->id]);
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => null, 'vendor_name' => 'Detached manual']);
    expect($expense->vendor_name)->toBe('Detached manual');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => $vendor->id]);
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => null, 'vendor_name' => null]);
    expect($expense->wedding_vendor_id)->toBeNull();
    expect($expense->vendor_name)->toBeNull();
    expect($expense->amount)->toBe('100');
    expect($expense->description)->toBe('Invoice');
    expect($expense->payment_status)->toBeNull();
    expect($budget->fresh()->estimated_amount)->toBe($budget->estimated_amount);
    expect($vendor->fresh()->payment_status)->toBe('unpaid');
});

test('Expense rejects foreign missing Vendor and conflicting client snapshots through HTTP', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create();
    $foreign = WeddingVendor::factory()->create();
    $base = ['expected_cycle' => '1', 'paid_amount' => '0', 'amount' => 10, 'expense_date' => '2027-01-15', 'description' => 'Invoice'];
    $url = route('weddings.budgets.expenses.store', [$budget->wedding, $budget]);
    $this->actingAs($user)->post($url, [...$base, 'wedding_vendor_id' => $foreign->id])->assertSessionHasErrors('wedding_vendor_id');
    $this->post($url, [...$base, 'wedding_vendor_id' => 99999999])->assertSessionHasErrors('wedding_vendor_id');
    $this->post($url, [...$base, 'wedding_vendor_id' => $vendor->id, 'vendor_name' => 'Fake'])->assertSessionHasErrors('vendor_name');
    $this->post($url, [...$base, 'wedding_vendor_id' => $vendor->id])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('expenses', ['budget_id' => $budget->id, 'wedding_vendor_id' => $vendor->id, 'vendor_name' => $vendor->vendor_name]);
    $this->assertDatabaseCount('expenses', 1);
});

test('Expense purpose is required and nonblank on create and explicit update', function (mixed $purpose) {
    [$user, $budget] = vendorExpenseContext();
    $expense = Expense::factory()->for($budget)->create();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$budget->wedding, $budget]), ['expected_cycle' => '1',
        'description' => $purpose, 'amount' => 1, 'expense_date' => '2027-01-15',
    ])->assertSessionHasErrors('description');
    $this->patch(route('weddings.budgets.expenses.update', [$budget->wedding, $budget, $expense]), ['expected_cycle' => '1', 'description' => $purpose])->assertSessionHasErrors('description');
    expect($expense->fresh()->description)->toBe($expense->description);
})->with(['null' => [null], 'empty' => [''], 'Unicode spaces' => ["\u{00a0}\u{3000}"]]);

test('association resolver reloads persisted Wedding authority and rejects foreign or corrupt categories', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create();
    $resolve = app(ResolveWeddingVendor::class);
    expect(DB::transaction(fn () => $resolve->handle($user, $budget->wedding, $vendor->id))->id)->toBe($vendor->id);
    $foreign = WeddingVendor::factory()->create();
    expect(fn () => DB::transaction(fn () => $resolve->handle($user, $budget->wedding, $foreign->id)))->toThrow(ValidationException::class);
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($budget->wedding)->create();
    expect(fn () => DB::transaction(fn () => $resolve->handle($member, $budget->wedding, $vendor->id)))->toThrow(AuthorizationException::class);
});

test('unrelated Expense PATCH refuses a persisted blank legacy purpose until a real purpose is supplied', function () {
    [$user, $budget] = vendorExpenseContext();
    $expense = Expense::factory()->for($budget)->create(['amount' => 5, 'description' => "\u{00a0}\u{3000}"]);
    expect(fn () => app(UpdateExpense::class)->handle($user, $expense, ['amount' => 10]))->toThrow(ValidationException::class);
    expect($expense->fresh()->amount)->toBe('5');
    $this->actingAs($user)->patch(route('weddings.budgets.expenses.update', [$budget->wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 10])->assertSessionHasErrors('description');
    $this->patch(route('weddings.budgets.expenses.update', [$budget->wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 10, 'description' => 'Reviewed real invoice purpose'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'amount' => '10', 'description' => 'Reviewed real invoice purpose']);
});
