<?php

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('canonical Vendor key is nullable unique and permits several Manual NULL rows', function () {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    Expense::factory()->count(2)->for($budget)->create(['canonical_vendor_id' => null, 'source' => 'manual']);
    Expense::factory()->for($budget)->create([
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'source' => 'vendor_agreement',
    ]);

    expect(fn () => Expense::factory()->for($budget)->create([
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'source' => 'vendor_agreement',
    ]))->toThrow(QueryException::class);
});

test('Vendor Budget canonical Vendor and Expense Budget references restrict deletion', function () {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['budget_id' => $budget->id]);
    $expense = Expense::factory()->for($budget)->create([
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'source' => 'vendor_agreement',
    ]);

    expect(fn () => $vendor->delete())->toThrow(QueryException::class)
        ->and(fn () => $budget->delete())->toThrow(QueryException::class);

    $this->assertModelExists($vendor);
    $this->assertModelExists($budget);
    $this->assertModelExists($expense);
});

test('source and canonical link checks reject inconsistent rows', function (string $state) {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();

    expect(fn () => Expense::factory()->for($budget)->create(match ($state) {
        'canonical_without_agreement' => ['source' => 'manual', 'canonical_vendor_id' => $vendor->id, 'wedding_vendor_id' => $vendor->id],
        'agreement_without_key' => ['source' => 'vendor_agreement', 'canonical_vendor_id' => null, 'wedding_vendor_id' => null],
    }))->toThrow(QueryException::class);
})->with(['canonical_without_agreement', 'agreement_without_key']);

test('the database source check rejects an unknown source written outside the enum cast', function () {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();

    expect(fn () => DB::table('expenses')->insert([
        'budget_id' => $budget->id,
        'name' => 'Legacy source',
        'source' => 'legacy_unknown',
        'payment_history_protected' => false,
        'amount' => 100,
        'expense_date' => '2027-01-15',
    ]))->toThrow(QueryException::class);
});

test('a Vendor Budget reference restricts Budget deletion without any Expense', function () {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    WeddingVendor::factory()->for($wedding)->create(['budget_id' => $budget->id]);

    expect(fn () => $budget->delete())->toThrow(QueryException::class);
    $this->assertModelExists($budget);
});

test('enforcement down refuses dependent financial data before changing the schema', function (string $state) {
    $wedding = Wedding::factory()->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_id' => $state === 'vendor-budget' ? $budget->id : null,
    ]);
    $expense = $state === 'vendor-budget' ? null : Expense::factory()->for($budget)->create(match ($state) {
        'canonical' => [
            'source' => 'vendor_agreement',
            'canonical_vendor_id' => $vendor->id,
            'wedding_vendor_id' => $vendor->id,
            'payment_history_protected' => false,
        ],
        'protection' => ['payment_history_protected' => true],
        'source' => [
            'source' => 'historical_vendor_agreement',
            'canonical_vendor_id' => null,
            'wedding_vendor_id' => null,
        ],
    });
    $migration = require database_path('migrations/2026_12_19_060245_enforce_budget_vendor_financial_integrity.php');
    $expenseBefore = $expense?->fresh()->getAttributes();
    $vendorBefore = $vendor->fresh()->getAttributes();

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'must be preserved');

    expect($vendor->fresh()->getAttributes())->toBe($vendorBefore);
    if ($expense !== null) {
        expect($expense->fresh()->getAttributes())->toBe($expenseBefore);
    }
    expect(DB::table('information_schema.referential_constraints')
        ->where('constraint_schema', DB::getDatabaseName())
        ->where('constraint_name', 'expenses_canonical_vendor_id_foreign')->exists())->toBeTrue();
})->with(['canonical', 'protection', 'source', 'vendor-budget']);
