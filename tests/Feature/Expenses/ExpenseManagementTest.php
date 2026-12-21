<?php

use App\Actions\Expenses\UpdateExpense;
use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{User, Wedding, Budget} */
function expenseOwnerContext(): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();

    return [$user, $wedding, Budget::factory()->for($wedding)->create(['estimated_amount' => 50000000])];
}

test('Owner creates a plain text vendor Expense with optional null fields and immutable parent', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Vendor deposit', 'paid_amount' => '0', 'vendor_name' => "\u{00a0}Vendor without marketplace record\u{3000}",
        'amount' => 0, 'expense_date' => '2030-01-01', 'description' => 'Service invoice',
    ])->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
    $expense = $budget->expenses()->sole();
    expect($expense->name)->toBe('Vendor deposit');
    expect($expense->vendor_name)->toBe('Vendor without marketplace record');
    expect($expense->amount)->toBe('0');
    expect($expense->description)->toBe('Service invoice');
    expect($expense->notes)->toBeNull();
    expect($expense->payment_status)->toBeNull();
    expect($expense->budget_id)->toBe($budget->id);
});

test('Expense partial updates preserve omitted values and legacy payment while null clears optional text', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $expense = Expense::factory()->for($budget)->create([
        'vendor_name' => 'Original', 'description' => 'Invoice', 'notes' => 'Private', 'payment_status' => 'legacy-status',
        'paid_amount' => '0', 'payment_history_protected' => false,
    ]);
    $this->actingAs($user)->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1',
        'amount' => '999999999999999', 'notes' => null,
    ])->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
    $expense->refresh();
    expect($expense->amount)->toBe('999999999999999');
    expect($expense->description)->toBe('Invoice');
    expect($expense->notes)->toBeNull();
    expect($expense->vendor_name)->toBe('Original');
    expect($expense->payment_status)->toBe('legacy-status');
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1',
        'vendor_name' => '  New vendor  ', 'expense_date' => '2020-02-29',
    ])->assertSessionHasNoErrors();
    expect($expense->fresh()->vendor_name)->toBe('New vendor');
    expect($expense->fresh()->expense_date->toDateString())->toBe('2020-02-29');
    $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])
        ->assertRedirect(route('weddings.budgets.show', [$wedding, $budget]));
    $this->assertModelMissing($expense);
    $this->assertModelExists($budget);
});

test('Expense create rejects missing required fields', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1'])
        ->assertSessionHasErrors(['name', 'amount', 'expense_date', 'paid_amount']);
    $this->assertDatabaseCount('expenses', 0);
});

test('Expense normalizes blank manual names and rejects invalid name types and length', function (mixed $vendor, bool $accepted) {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $response = $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Payment', 'paid_amount' => '0', 'vendor_name' => $vendor, 'amount' => 100,
        'expense_date' => '2027-01-15', 'description' => 'Invoice',
    ]);
    if ($accepted) {
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expenses', ['budget_id' => $budget->id, 'vendor_name' => null]);
    } else {
        $response->assertSessionHasErrors('vendor_name');
        $this->assertDatabaseCount('expenses', 0);
    }
})->with(['empty' => ['', true], 'spaces' => ['   ', true], 'Unicode spaces' => ["\u{00a0}\u{3000}", true], 'oversized' => [str_repeat('A', 256), false], 'array' => [[], false]]);

test('Expense rejects invalid amount dates and optional field types', function (string $field, mixed $value) {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $payload = ['name' => 'Payment', 'paid_amount' => '0', 'vendor_name' => 'Vendor',
        'amount' => 100, 'expense_date' => '2027-01-15', 'description' => 'Invoice'];
    $payload[$field] = $value;
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), $payload)
        ->assertSessionHasErrors($field);
    $this->assertDatabaseCount('expenses', 0);
})->with(['negative amount' => ['amount', -1], 'fractional' => ['amount', '1.5'],
    'scientific' => ['amount', '1e5'], 'overflow' => ['amount', '1000000000000000'],
    'float' => ['amount', 1.0], 'invalid date' => ['expense_date', '2027-02-30'],
    'date format' => ['expense_date', '15/01/2027'], 'invalid description' => ['description', []],
    'invalid notes' => ['notes', []]]);

test('Expense rejects inactive payment parent category and role controls including null payment', function (string $field, mixed $value) {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $expense = Expense::factory()->for($budget)->create(['payment_status' => 'legacy']);
    $this->actingAs($user)->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1',
        'amount' => 100, $field => $value,
    ])->assertSessionHasErrors($field);
    expect($expense->fresh()->payment_status)->toBe('legacy');
    expect($expense->fresh()->amount)->toBe($expense->amount);
})->with(['payment' => ['payment_status', 'Paid'], 'null payment' => ['payment_status', null],
    'budget' => ['budget_id', 999], 'Wedding' => ['wedding_id', 999],
    'category' => ['budget_category_id', 999], 'category alias' => ['category_id', 999],
    'user' => ['user_id', 999], 'role' => ['role', 'owner'], 'vendor FK' => ['vendor_id', 999]]);

test('duplicate lookup finds normalized linked Names across same-Wedding Budgets without matching amount', function () {
    [$user, $wedding, $currentBudget] = expenseOwnerContext();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $existing = Expense::factory()->for($otherBudget)->for($vendor)->create([
        'name' => 'Catering Équipe',
        'amount' => '9000',
    ]);

    $this->actingAs($user)->getJson(route('weddings.budgets.show', [
        'wedding' => $wedding,
        'budget' => $currentBudget,
        'expense_duplicate_name' => " catering E\u{0301}QUIPE ",
        'expense_duplicate_vendor_id' => (string) $vendor->id,
    ]))->assertExactJson(['duplicate' => true]);

    $selfVendor = WeddingVendor::factory()->for($wedding)->create();
    $self = Expense::factory()->for($currentBudget)->for($selfVendor)->create([
        'name' => 'Catering Équipe',
    ]);
    $this->getJson(route('weddings.budgets.show', [
        'wedding' => $wedding,
        'budget' => $currentBudget,
        'expense_duplicate_name' => 'Catering Équipe',
        'expense_duplicate_vendor_id' => (string) $selfVendor->id,
        'expense_duplicate_exclude_id' => (string) $self->id,
    ]))->assertExactJson(['duplicate' => false]);
});

test('duplicate lookup includes an active Vendor agreement Expense', function () {
    [$user, $wedding, $currentBudget] = expenseOwnerContext();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['agreed_price' => '100']);
    $vendor->forceFill([
        'budget_id' => $otherBudget->id,
        'financial_sync_state' => WeddingVendorFinancialSyncState::Enabled,
    ])->save();
    $expense = Expense::factory()->for($otherBudget)->for($vendor)->create([
        'name' => 'Photographer agreement',
        'amount' => '100',
        'source' => ExpenseSource::VendorAgreement,
        'canonical_vendor_id' => $vendor->id,
    ]);

    $this->actingAs($user)->getJson(route('weddings.budgets.show', [
        'wedding' => $wedding,
        'budget' => $currentBudget,
        'expense_duplicate_name' => ' photographer AGREEMENT ',
        'expense_duplicate_vendor_id' => (string) $vendor->id,
    ]))->assertExactJson(['duplicate' => true]);
    $this->assertModelExists($expense);
});

test('duplicate lookup excludes unlinked Historical and cancelled automatic Expenses', function () {
    [$user, $wedding, $currentBudget] = expenseOwnerContext();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $cancelledVendor = WeddingVendor::factory()->for($wedding)->create([
        'booking_status' => WeddingVendorBookingStatus::Cancelled,
        'financial_sync_state' => WeddingVendorFinancialSyncState::Enabled,
    ]);
    Expense::factory()->for($otherBudget)->create(['name' => 'Excluded charge']);
    Expense::factory()->for($otherBudget)->create([
        'name' => 'Excluded charge',
        'source' => ExpenseSource::HistoricalVendorAgreement,
        'wedding_vendor_id' => null,
        'canonical_vendor_id' => null,
    ]);
    Expense::factory()->for($otherBudget)->for($cancelledVendor)->create([
        'name' => 'Excluded charge',
        'source' => ExpenseSource::VendorAgreement,
        'canonical_vendor_id' => $cancelledVendor->id,
    ]);

    $this->actingAs($user)->getJson(route('weddings.budgets.show', [
        'wedding' => $wedding,
        'budget' => $currentBudget,
        'expense_duplicate_name' => 'Excluded charge',
        'expense_duplicate_vendor_id' => (string) $cancelledVendor->id,
    ]))->assertExactJson(['duplicate' => false]);
});

test('read-only Wedding Member cannot query duplicate existence', function () {
    [, $wedding, $budget] = expenseOwnerContext();
    $member = User::factory()->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    $this->actingAs($member)->getJson(route('weddings.budgets.show', [
        'wedding' => $wedding,
        'budget' => $budget,
        'expense_duplicate_name' => 'Private Expense',
        'expense_duplicate_vendor_id' => (string) $vendor->id,
    ]))->assertForbidden();
});

test('Expense exceeding estimate persists with negative remaining and an over budget indicator', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    Expense::factory()->for($budget)->create(['amount' => 45000000]);
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Additional service', 'paid_amount' => '0', 'vendor_name' => 'Another vendor',
        'amount' => 10000000, 'expense_date' => '2027-01-15', 'description' => 'Additional invoice',
    ])->assertSessionHasNoErrors();
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('budget.total_expense', '55000000')
        ->where('budget.remaining_budget', '-5000000')->where('budget.is_over_budget', true)
        ->where('budget.expenses_count', 2)->has('expenses', 2)->missing('expenses.0.payment_status'));
    expect($budget->fresh()->estimated_amount)->toBe('50000000');
    expect($budget->expenses()->whereNotNull('payment_status')->count())->toBe(0);
    $this->patch(route('weddings.budgets.update', [$wedding, $budget]), ['expected_cycle' => '1', 'estimated_amount' => 0])->assertSessionHasNoErrors();
    $this->get(route('weddings.budgets.show', [$wedding, $budget]))->assertInertia(fn (Assert $page) => $page
        ->component('project/budget/budget-manage')->where('budget.remaining_budget', '-55000000'));
});

test('Expense policies enforce contextual read and mutation permissions', function (string $role, bool $read, bool $write) {
    $user = User::factory()->create();
    $budget = Budget::factory()->create();
    if ($role !== 'unrelated') {
        WeddingMember::factory()->for($user)->for($budget->wedding)->create(['role' => $role]);
    }
    $expense = Expense::factory()->for($budget)->create();
    $gate = Gate::forUser($user);
    expect($gate->allows('viewAny', [Expense::class, $budget]))->toBe($read);
    expect($gate->allows('view', $expense))->toBe($read);
    expect($gate->allows('create', [Expense::class, $budget]))->toBe($write);
    expect($gate->allows('update', $expense))->toBe($write);
    expect($gate->allows('delete', $expense))->toBe($write);
})->with(['owner' => ['owner', true, true], 'member' => ['member', true, false], 'unrelated' => ['unrelated', false, false]]);

test('Member and unrelated users cannot mutate Expenses', function (string $role) {
    [$owner, $wedding, $budget] = expenseOwnerContext();
    $user = User::factory()->create();
    if ($role === 'member') {
        WeddingMember::factory()->for($user)->for($wedding)->create();
    }
    $expense = Expense::factory()->for($budget)->create();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $budget]), ['expected_cycle' => '1'])->assertForbidden();
    $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 1])->assertForbidden();
    $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])->assertForbidden();
    $this->assertModelExists($expense);
    expect($expense->fresh()->amount)->toBe($expense->amount);
})->with(['member', 'unrelated']);

test('three level scoped bindings reject foreign Budget and wrong Budget Expense IDs', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $sibling = Budget::factory()->for($wedding)->create();
    $siblingExpense = Expense::factory()->for($sibling)->create();
    $foreign = Budget::factory()->create();
    $foreignExpense = Expense::factory()->for($foreign)->create();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$wedding, $foreign]), ['expected_cycle' => '1'])->assertNotFound();
    foreach ([$siblingExpense, $foreignExpense] as $expense) {
        $this->patch(route('weddings.budgets.expenses.update', [$wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 1])->assertNotFound();
        $this->delete(route('weddings.budgets.expenses.destroy', [$wedding, $budget, $expense]), ['expected_cycle' => '1'])->assertNotFound();
        $this->assertModelExists($expense);
    }
});

test('Expense Actions resolve persisted parents rather than forged loaded relationships', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $foreignExpense = Expense::factory()->create();
    $foreignExpense->setRelation('budget', $budget);
    expect(fn () => app(UpdateExpense::class)->handle($user, $foreignExpense, ['amount' => 1]))
        ->toThrow(AuthorizationException::class);
    expect($foreignExpense->fresh()->amount)->toBe($foreignExpense->amount);
});

test('a persisted Vendor agreement with unequal Vendor IDs is rejected by the backend before mutation', function () {
    [$user, $wedding, $budget] = expenseOwnerContext();
    $canonicalVendor = WeddingVendor::factory()->for($wedding)->create();
    $linkedVendor = WeddingVendor::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create([
        'source' => ExpenseSource::VendorAgreement->value,
        'canonical_vendor_id' => $canonicalVendor->id,
        'wedding_vendor_id' => $linkedVendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);

    // The narrowed database CHECK no longer compares the two Vendor columns.
    expect($expense->fresh()->canonical_vendor_id)->toBe($canonicalVendor->id)
        ->and($expense->fresh()->wedding_vendor_id)->toBe($linkedVendor->id);

    expect(fn () => app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '10']))
        ->toThrow(ValidationException::class);

    expect($expense->fresh()->paid_amount)->toBe('0')
        ->and($expense->fresh()->canonical_vendor_id)->toBe($canonicalVendor->id)
        ->and($expense->fresh()->wedding_vendor_id)->toBe($linkedVendor->id);
});
