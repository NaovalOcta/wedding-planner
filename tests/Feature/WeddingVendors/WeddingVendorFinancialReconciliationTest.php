<?php

use App\Actions\WeddingVendors\ReconcileBudgetVendorFinancialData;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;

/** @return array{User, Wedding, Budget, WeddingVendor} */
function reconciliationContext(string $price = '987654321'): array
{
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => $price,
    ]);

    return [$user, $wedding, $budget, $vendor];
}

/** @param array<string, mixed> $entry */
function approvedMapping(Wedding $wedding, array $entry): array
{
    return [
        'wedding_id' => (string) $wedding->id,
        'approved_by' => 'owner-1',
        'approved_at' => '2026-12-19T00:00:00Z',
        'entries' => [$entry],
    ];
}

test('dry-run is deterministic and writes nothing', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $expense = Expense::factory()->for($budget)->for($vendor)->create([
        'name' => 'Legacy name',
        'source' => 'manual',
        'canonical_vendor_id' => null,
        'paid_amount' => null,
        'payment_history_protected' => true,
    ]);

    $first = app(ReconcileBudgetVendorFinancialData::class)->handle($wedding);
    $second = app(ReconcileBudgetVendorFinancialData::class)->handle($wedding);

    expect($first)->toBe($second)
        ->and($first['mode'])->toBe('dry-run')
        ->and($first['entries'][0]['classification'])->toBe('pending_mapping');
    $this->assertDatabaseCount('expenses', 1);
    expect($vendor->fresh()->financial_sync_state->value)->toBe('pending_review')
        ->and($expense->fresh()->canonical_vendor_id)->toBeNull();
});

test('reconciliation classifies zero price Cancelled and represented Vendors without writing', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);

    $vendor->forceFill(['agreed_price' => '0'])->save();
    expect($reconcile->handle($wedding)['entries'][0]['classification'])->toBe('no_positive_price');

    $vendor->forceFill(['agreed_price' => '100', 'booking_status' => 'cancelled'])->save();
    expect($reconcile->handle($wedding)['entries'][0]['classification'])->toBe('cancelled');

    $vendor->forceFill(['booking_status' => 'not_booked'])->save();
    Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    expect($reconcile->handle($wedding)['entries'][0]['classification'])->toBe('represented');
    $this->assertDatabaseCount('vendor_obligation_resolutions', 0);
});

test('exact approved mapping reuses the legacy representation preserving identity and payment', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $expense = Expense::factory()->for($budget)->for($vendor)->create([
        'name' => 'Legacy name',
        'vendor_name' => 'Legacy vendor',
        'source' => 'manual',
        'canonical_vendor_id' => null,
        'amount' => '987654321',
        'paid_amount' => null,
        'payment_history_protected' => true,
        'expense_date' => '2027-01-15',
    ]);
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => (string) $expense->id,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'unknown',
    ];
    $dryRun = $reconcile->handle($wedding, approvedMapping($wedding, $entry));
    expect($dryRun['entries'][0]['classification'])->toBe('mapped_reuse');
    $entry['expected_fingerprint'] = $dryRun['entries'][0]['fingerprint'];

    $report = $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true);

    expect($report['applied'])->toBe(1);
    $expenseId = $expense->id;
    $expense->refresh();
    expect($expense->id)->toBe($expenseId)
        ->and($expense->source->value)->toBe('vendor_agreement')
        ->and($expense->canonical_vendor_id)->toBe($vendor->id)
        ->and($expense->wedding_vendor_id)->toBe($vendor->id)
        ->and($expense->paid_amount)->toBeNull()
        ->and($expense->payment_history_protected)->toBeTrue()
        ->and($expense->name)->toBe('Legacy name')
        ->and($expense->vendor_name)->toBe('Legacy vendor')
        ->and($expense->expense_date->toDateString())->toBe('2027-01-15');
    expect($vendor->fresh()->financial_sync_state->value)->toBe('enabled');
    $this->assertDatabaseCount('expenses', 1);
});

test('exact approved mapping creates one representation only after proving none exists', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'never_paid',
    ];
    $dryRun = $reconcile->handle($wedding, approvedMapping($wedding, $entry));
    expect($dryRun['entries'][0]['classification'])->toBe('mapped_create')
        ->and($dryRun['entries'][0]['reason'])->toBeNull();
    $entry['expected_fingerprint'] = $dryRun['entries'][0]['fingerprint'];

    $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true);

    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    expect($expense->source->value)->toBe('vendor_agreement')
        ->and($expense->wedding_vendor_id)->toBe($vendor->id)
        ->and($expense->budget_id)->toBe($budget->id)
        ->and($expense->amount)->toBe('987654321')
        ->and($expense->paid_amount)->toBe('0')
        ->and($expense->payment_history_protected)->toBeFalse()
        ->and($expense->name)->toBe('Kesepakatan harga — '.$vendor->vendor_name);
});

test('unknown payment classification stays NULL and protected when creating a representation', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'unknown',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];
    $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true);

    $expense = Expense::query()->where('canonical_vendor_id', $vendor->id)->sole();
    expect($expense->paid_amount)->toBeNull()
        ->and($expense->payment_history_protected)->toBeTrue();
});

test('apply rejects a stale fingerprint without writing', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'unknown',
        'expected_fingerprint' => str_repeat('a', 64),
    ];

    expect(fn () => app(ReconcileBudgetVendorFinancialData::class)->handle($wedding, approvedMapping($wedding, $entry), apply: true))
        ->toThrow(RuntimeException::class, 'stale');
    $this->assertDatabaseCount('expenses', 0);
    expect($vendor->fresh()->financial_sync_state->value)->toBe('pending_review');
});

test('apply rejects a cross-Wedding Budget mapping without writing', function () {
    [, $wedding, , $vendor] = reconciliationContext();
    $foreignBudget = Budget::factory()->create();
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $foreignBudget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'unknown',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];

    expect(fn () => $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true))
        ->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('expenses', 0);
});

test('apply refuses to create while the Vendor is Cancelled or has an invalid linked row', function (string $state) {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    if ($state === 'cancelled') {
        $vendor->forceFill(['booking_status' => 'cancelled'])->save();
    } else {
        Expense::factory()->for($budget)->create([
            'source' => 'historical_vendor_agreement',
            'canonical_vendor_id' => null,
            'wedding_vendor_id' => $vendor->id,
            'amount' => '987654321',
            'paid_amount' => '0',
            'payment_history_protected' => true,
        ]);
    }
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'unknown',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];

    expect(fn () => $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true))
        ->toThrow(RuntimeException::class);
})->with(['cancelled', 'invalid-linked']);

test('retry after a successful mapping is idempotent and does not duplicate the canonical row', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => null,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'never_paid',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];
    $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true);
    $retry = $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true);

    expect($retry['already_applied'])->toBe(1);
    $this->assertDatabaseCount('expenses', 1);
});

test('dry-run output is redacted and never contains monetary values', function () {
    [, $wedding] = reconciliationContext('987654321');
    $report = app(ReconcileBudgetVendorFinancialData::class)->handle($wedding);

    expect($report['entries'][0])->not->toHaveKey('amount')
        ->and($report['entries'][0])->not->toHaveKey('agreed_price')
        ->and(json_encode($report))->not->toContain('987654321');
});

test('apply requires an owner-approved mapping for the exact Wedding', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();

    expect(fn () => app(ReconcileBudgetVendorFinancialData::class)->handle($wedding, [], apply: true))
        ->toThrow(RuntimeException::class, 'owner-approved mapping');
});

test('a mapping cannot point to a foreign Budget or a mismatched obligation amount', function (string $case) {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($case === 'foreign-budget' ? $otherBudget : $budget)->create([
        'name' => 'Candidate representation',
        'source' => 'manual',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => $vendor->id,
        'amount' => $case === 'amount-mismatch' ? '1' : '987654321',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => (string) $expense->id,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'never_paid',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];

    expect(fn () => $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true))
        ->toThrow(RuntimeException::class);
    expect($expense->fresh()->canonical_vendor_id)->toBeNull();
})->with(['foreign-budget', 'amount-mismatch']);

test('a mapping cannot replace a known positive payment with a never-paid classification', function () {
    [, $wedding, $budget, $vendor] = reconciliationContext();
    $expense = Expense::factory()->for($budget)->for($vendor)->create([
        'name' => 'Paid representation',
        'source' => 'manual',
        'canonical_vendor_id' => null,
        'amount' => '987654321',
        'paid_amount' => '25',
        'payment_history_protected' => true,
    ]);
    $reconcile = app(ReconcileBudgetVendorFinancialData::class);
    $entry = [
        'vendor_id' => (string) $vendor->id,
        'budget_id' => (string) $budget->id,
        'expense_id' => (string) $expense->id,
        'obligation_amount' => '987654321',
        'payment_provenance' => 'never_paid',
    ];
    $entry['expected_fingerprint'] = $reconcile->handle($wedding, approvedMapping($wedding, $entry))['entries'][0]['fingerprint'];

    expect(fn () => $reconcile->handle($wedding, approvedMapping($wedding, $entry), apply: true))
        ->toThrow(RuntimeException::class);
    expect($expense->fresh()->paid_amount)->toBe('25')
        ->and($expense->fresh()->payment_history_protected)->toBeTrue();
});
