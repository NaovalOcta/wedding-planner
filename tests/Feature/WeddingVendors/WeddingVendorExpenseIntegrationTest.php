<?php

use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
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
    $base = ['name' => 'Service invoice', 'paid_amount' => '0', 'amount' => '999999999999999',
        'expense_date' => '2027-01-15', 'description' => 'Service invoice'];
    $create = app(CreateExpense::class);

    $none = $create->handle($user, $budget, $base);
    $manual = $create->handle($user, $budget, [...$base, 'vendor_name' => 'Historical name']);
    $selected = $create->handle($user, $budget, [...$base, 'wedding_vendor_id' => (string) $vendor->id]);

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

test('positive Vendor agreements reuse one Expense and preserve its payment identity and first date', function () {
    [$user, $budget] = vendorExpenseContext();
    $nextBudget = Budget::factory()->for($budget->wedding)->create();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $budget->wedding, [
        'vendor_name' => 'Band',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    $firstDate = $expense->expense_date->toDateString();

    expect($vendor->booking_status->value)->toBe('not_booked')
        ->and($vendor->financial_sync_state->value)->toBe('enabled')
        ->and($expense->source->value)->toBe('vendor_agreement')
        ->and($expense->wedding_vendor_id)->toBe($vendor->id)
        ->and($expense->name)->toBe('Kesepakatan harga — Band')
        ->and($expense->paid_amount)->toBe('0')
        ->and($expense->payment_history_protected)->toBeFalse();

    app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '25']);
    $vendor = app(UpdateWeddingVendor::class)->handle($user, $vendor, [
        'agreed_price' => '150',
        'budget_id' => (string) $nextBudget->id,
    ]);

    $updatedExpense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    expect($updatedExpense->id)->toBe($expense->id)
        ->and($updatedExpense->budget_id)->toBe($nextBudget->id)
        ->and($updatedExpense->amount)->toBe('150')
        ->and($updatedExpense->paid_amount)->toBe('25')
        ->and($updatedExpense->payment_history_protected)->toBeTrue()
        ->and($updatedExpense->name)->toBe($expense->name)
        ->and($updatedExpense->vendor_name)->toBe('Band')
        ->and($updatedExpense->expense_date->toDateString())->toBe($firstDate);
});

test('positive agreements require a same-Wedding Budget and cancellation preserves the obligation', function () {
    [$user, $budget] = vendorExpenseContext();
    $create = app(CreateWeddingVendor::class);

    expect(fn () => $create->handle($user, $budget->wedding, [
        'vendor_name' => 'Unassigned band',
        'budget_category_id' => $budget->budget_category_id,
        'agreed_price' => '100',
    ]))->toThrow(ValidationException::class);

    $zeroPrice = $create->handle($user, $budget->wedding, [
        'vendor_name' => 'No-cost band',
        'budget_category_id' => $budget->budget_category_id,
        'agreed_price' => '0',
    ]);
    expect(Expense::query()->where('canonical_vendor_id', $zeroPrice->id)->exists())->toBeFalse();

    $vendor = $create->handle($user, $budget->wedding, [
        'vendor_name' => 'Booked band',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    $cancelled = app(UpdateWeddingVendor::class)->handle($user, $vendor, [
        'booking_status' => 'cancelled',
    ]);

    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $cancelled, [
        'agreed_price' => '0',
    ]))->toThrow(ValidationException::class);

    app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '20']);
    expect($expense->fresh()->paid_amount)->toBe('20')
        ->and($expense->fresh()->payment_history_protected)->toBeTrue()
        ->and(Expense::query()->where('canonical_vendor_id', $vendor->id)->count())->toBe(1);
});

test('Vendor price activation refuses a linked automatic Expense whose Vendor IDs disagree', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = app(CreateWeddingVendor::class)->handle($user, $budget->wedding, [
        'vendor_name' => 'Band',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '0',
    ]);
    $otherVendor = WeddingVendor::factory()->for($budget->wedding)->create();
    $mismatchedExpense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'wedding_vendor_id' => $vendor->id,
        'canonical_vendor_id' => $otherVendor->id,
        'amount' => '25',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);

    expect(fn () => app(UpdateWeddingVendor::class)->handle($user, $vendor, [
        'agreed_price' => '25',
    ]))->toThrow(ValidationException::class);

    expect($vendor->fresh()->agreed_price)->toBe('0');
    $this->assertModelExists($mismatchedExpense);
    $this->assertDatabaseCount('expenses', 1);
});

test('the database refuses a Manual Expense with a canonical key before Vendor activation can see it', function () {
    [, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create();
    $otherVendor = WeddingVendor::factory()->for($budget->wedding)->create();

    expect(fn () => Expense::factory()->for($budget)->create([
        'source' => 'manual',
        'wedding_vendor_id' => $vendor->id,
        'canonical_vendor_id' => $otherVendor->id,
        'amount' => '25',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]))->toThrow(QueryException::class);
});

test('Expense snapshot follows the complete relink detach and manual PATCH contract', function () {
    [$user, $budget] = vendorExpenseContext();
    $vendor = WeddingVendor::factory()->for($budget->wedding)->create(['vendor_name' => 'Original']);
    $other = WeddingVendor::factory()->for($budget->wedding)->create(['vendor_name' => 'Other']);
    $expense = app(CreateExpense::class)->handle($user, $budget, ['name' => 'Invoice', 'paid_amount' => '0', 'amount' => 50,
        'expense_date' => '2027-01-15', 'description' => 'Invoice', 'wedding_vendor_id' => (string) $vendor->id]);
    app(UpdateWeddingVendor::class)->handle($user, $vendor, ['vendor_name' => 'Renamed', 'booking_status' => 'booked']);
    $update = app(UpdateExpense::class);

    $expense = $update->handle($user, $expense, ['amount' => 100]);
    expect($expense->vendor_name)->toBe('Original');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => (string) $vendor->id]);
    expect($expense->vendor_name)->toBe('Original');
    expect(fn () => $update->handle($user, $expense, ['vendor_name' => 'Forged']))->toThrow(ValidationException::class);
    expect(fn () => $update->handle($user, $expense, ['wedding_vendor_id' => (string) $vendor->id, 'vendor_name' => null]))->toThrow(ValidationException::class);
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => (string) $other->id]);
    expect($expense->vendor_name)->toBe('Other');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => null]);
    expect($expense->vendor_name)->toBe('Other');
    $expense = $update->handle($user, $expense, ['vendor_name' => 'Manual']);
    expect($expense->vendor_name)->toBe('Manual');
    $expense = $update->handle($user, $expense, ['vendor_name' => null]);
    expect($expense->vendor_name)->toBeNull();
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => (string) $other->id]);
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => null, 'vendor_name' => 'Detached manual']);
    expect($expense->vendor_name)->toBe('Detached manual');
    $expense = $update->handle($user, $expense, ['wedding_vendor_id' => (string) $vendor->id]);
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
    $base = ['expected_cycle' => '1', 'name' => 'Invoice', 'paid_amount' => '0',
        'amount' => 10, 'expense_date' => '2027-01-15', 'description' => 'Invoice'];
    $url = route('weddings.budgets.expenses.store', [$budget->wedding, $budget]);
    $this->actingAs($user)->post($url, [...$base, 'wedding_vendor_id' => (string) $foreign->id])->assertSessionHasErrors('wedding_vendor_id');
    $this->post($url, [...$base, 'wedding_vendor_id' => '99999999'])->assertSessionHasErrors('wedding_vendor_id');
    $this->post($url, [...$base, 'wedding_vendor_id' => (string) $vendor->id, 'vendor_name' => 'Fake'])->assertSessionHasErrors('vendor_name');
    $this->post($url, [...$base, 'wedding_vendor_id' => (string) $vendor->id])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('expenses', ['budget_id' => $budget->id, 'wedding_vendor_id' => (string) $vendor->id, 'vendor_name' => $vendor->vendor_name]);
    $this->assertDatabaseCount('expenses', 1);
});

test('Expense Name is required while Description may be blank or cleared', function (mixed $description) {
    [$user, $budget] = vendorExpenseContext();
    $expense = Expense::factory()->for($budget)->create();
    $this->actingAs($user)->post(route('weddings.budgets.expenses.store', [$budget->wedding, $budget]), ['expected_cycle' => '1',
        'paid_amount' => '0', 'amount' => 1, 'expense_date' => '2027-01-15',
    ])->assertSessionHasErrors('name');
    $this->post(route('weddings.budgets.expenses.store', [$budget->wedding, $budget]), ['expected_cycle' => '1',
        'name' => 'Keperluan', 'paid_amount' => '0', 'amount' => 1, 'expense_date' => '2027-01-15',
        'description' => $description,
    ])->assertSessionHasNoErrors();
    $this->patch(route('weddings.budgets.expenses.update', [$budget->wedding, $budget, $expense]),
        ['expected_cycle' => '1', 'description' => $description])->assertSessionHasNoErrors();
    expect($expense->fresh()->description)->toBe($description === 'Invoice details' ? $description : null);
})->with(['null' => [null], 'empty' => [''], 'Unicode spaces' => ["\u{00a0}\u{3000}"], 'meaningful' => ['Invoice details']]);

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

test('unrelated Expense PATCH keeps an optional blank Description while preserving Name', function () {
    [$user, $budget] = vendorExpenseContext();
    $expense = Expense::factory()->for($budget)->create(['amount' => 5, 'name' => 'Legacy purpose', 'description' => "\u{00a0}\u{3000}"]);
    $updated = app(UpdateExpense::class)->handle($user, $expense, ['amount' => 10]);
    expect($updated->amount)->toBe('10')
        ->and($updated->name)->toBe('Legacy purpose')
        ->and($updated->description)->toBe("\u{00a0}\u{3000}");
    $this->actingAs($user)->patch(route('weddings.budgets.expenses.update', [$budget->wedding, $budget, $expense]), ['expected_cycle' => '1', 'amount' => 11])->assertSessionHasNoErrors();
    expect($expense->fresh()->amount)->toBe('11')
        ->and($expense->fresh()->name)->toBe('Legacy purpose')
        ->and($expense->fresh()->description)->toBe("\u{00a0}\u{3000}");
});

test('two Vendors sharing one Budget each keep exactly one canonical Expense across retries', function () {
    [$user, $budget] = vendorExpenseContext();
    $create = app(CreateWeddingVendor::class);
    $first = $create->handle($user, $budget->wedding, [
        'vendor_name' => 'First Vendor',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '100',
    ]);
    $second = $create->handle($user, $budget->wedding, [
        'vendor_name' => 'Second Vendor',
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => (string) $budget->id,
        'agreed_price' => '200',
    ]);
    $firstExpense = Expense::query()->where('canonical_vendor_id', $first->id)->sole();
    $secondExpense = Expense::query()->where('canonical_vendor_id', $second->id)->sole();
    expect($firstExpense->id)->not->toBe($secondExpense->id);

    app(UpdateWeddingVendor::class)->handle($user, $first, ['agreed_price' => '150']);
    app(UpdateWeddingVendor::class)->handle($user, $first, ['agreed_price' => '175']);

    expect(Expense::query()->where('canonical_vendor_id', $first->id)->count())->toBe(1)
        ->and(Expense::query()->where('canonical_vendor_id', $first->id)->sole()->amount)->toBe('175')
        ->and($secondExpense->fresh()->amount)->toBe('200')
        ->and($secondExpense->fresh()->budget_id)->toBe($budget->id);
    $this->assertDatabaseCount('expenses', 2);
});
