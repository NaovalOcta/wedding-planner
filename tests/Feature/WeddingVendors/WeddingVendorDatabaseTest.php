<?php

use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('minimal stored vendor uses shared category and nullable business fields with server defaults', function () {
    $wedding = Wedding::factory()->create();
    $category = BudgetCategory::factory()->create(['name' => 'Venue']);
    $id = DB::table('wedding_vendors')->insertGetId([
        'wedding_id' => $wedding->id, 'budget_category_id' => $category->id, 'vendor_name' => 'Gedung Melati',
    ]);

    $this->assertDatabaseHas('wedding_vendors', ['id' => $id, 'booking_status' => 'not_booked',
        'priority' => 'low', 'payment_status' => 'unpaid', 'agreed_price' => null,
        'contact_person' => null, 'phone_number' => null, 'email' => null, 'notes' => null]);
    expect(Schema::hasColumn('wedding_vendors', 'vendor_category'))->toBeFalse();
    expect(fn () => DB::table('wedding_vendors')->where('id', $id)->update(['payment_status' => null]))->toThrow(QueryException::class);
    expect(fn () => DB::table('budget_categories')->where('id', $category->id)->delete())->toThrow(QueryException::class);
});

test('classified Expense fields stay required while optional text remains nullable', function () {
    $expense = Expense::factory()->create([
        'vendor_name' => null,
        'description' => null,
    ]);

    expect($expense->fresh()->wedding_vendor_id)->toBeNull();
    expect($expense->fresh()->name)->toBe('Expense');
    expect($expense->fresh()->source->value)->toBe('manual');
    expect($expense->fresh()->description)->toBeNull();
    expect($expense->fresh()->payment_history_protected)->toBeTrue();

    expect(fn () => Expense::factory()->create(['name' => null]))->toThrow(QueryException::class);
    expect(fn () => Expense::factory()->create(['payment_history_protected' => null]))->toThrow(QueryException::class);
});

test('incremental vendor mapping preserves identity money and legacy payment and refuses ambiguous data', function () {
    $expand = require database_path('migrations/2026_10_17_072738_update_wedding_vendor_fields_for_vendor_management.php');
    $finalize = require database_path('migrations/2026_10_17_072741_finalize_wedding_vendor_category_reference.php');
    DB::rollBack();
    $wedding = Wedding::factory()->create();
    $category = BudgetCategory::factory()->custom($wedding)->create(['name' => 'Legacy Venue']);
    $id = null;

    try {
        $finalize->down();
        $expand->down();
        $id = DB::table('wedding_vendors')->insertGetId(['wedding_id' => $wedding->id,
            'vendor_category' => 'Unknown label', 'vendor_name' => 'Preserved vendor', 'contact_person' => 'Contact',
            'phone_number' => '08123', 'email' => 'vendor@example.test', 'agreed_price' => '999999999999999',
            'booking_status' => 'booked', 'payment_status' => 'legacy-paid']);
        expect(fn () => $expand->up())->toThrow(RuntimeException::class, 'approved data decision');
        expect(Schema::hasColumn('wedding_vendors', 'budget_category_id'))->toBeFalse();
        DB::table('wedding_vendors')->where('id', $id)->update(['vendor_category' => 'Legacy Venue', 'booking_status' => 'unknown']);
        expect(fn () => $expand->up())->toThrow(RuntimeException::class);
        DB::table('wedding_vendors')->where('id', $id)->update(['booking_status' => 'booked']);
        $expand->up();
        $finalize->up();
        $this->assertDatabaseHas('wedding_vendors', ['id' => $id, 'budget_category_id' => $category->id,
            'vendor_name' => 'Preserved vendor', 'agreed_price' => '999999999999999', 'priority' => 'low', 'payment_status' => 'legacy-paid']);
        expect(fn () => $finalize->down())->toThrow(RuntimeException::class);
    } finally {
        DB::table('wedding_vendors')->where('id', $id)->delete();
        if (! Schema::hasColumn('wedding_vendors', 'budget_category_id')) {
            $expand->up();
        }
        if (Schema::hasColumn('wedding_vendors', 'vendor_category')) {
            $finalize->up();
        }
        $category->delete();
        $wedding->forceDelete();
        DB::beginTransaction();
    }
});

test('expense upgrade refuses missing legacy purpose and preserves valid financial data', function (mixed $description) {
    $migration = require database_path('migrations/2026_10_17_072739_link_expenses_to_wedding_vendors.php');
    $expand = require database_path('migrations/2026_12_19_060244_expand_budget_vendor_financial_integration.php');
    $enforcement = require database_path('migrations/2026_12_19_060245_enforce_budget_vendor_financial_integrity.php');
    DB::rollBack();
    $budget = Budget::factory()->create();
    $id = null;

    try {
        $enforcement->down();
        $migration->down();
        $id = DB::table('expenses')->insertGetId(['budget_id' => $budget->id, 'vendor_name' => 'Historical',
            'amount' => '999999999999999', 'expense_date' => '2027-01-15', 'description' => $description, 'payment_status' => 'legacy']);
        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'approved nonblank purposes');
        expect(Schema::hasColumn('expenses', 'wedding_vendor_id'))->toBeFalse();
        DB::table('expenses')->where('id', $id)->update(['description' => 'Reviewed invoice purpose']);
        $migration->up();
        $this->assertDatabaseHas('expenses', ['id' => $id, 'vendor_name' => 'Historical', 'wedding_vendor_id' => null,
            'amount' => '999999999999999', 'description' => 'Reviewed invoice purpose', 'payment_status' => 'legacy']);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    } finally {
        DB::table('expenses')->where('id', $id)->delete();
        if (! Schema::hasColumn('expenses', 'wedding_vendor_id')) {
            $migration->up();
        }
        $expand->down();
        $expand->up();
        $enforcement->up();
        $budget->delete();
        $budget->budgetCategory->delete();
        $budget->wedding->forceDelete();
        DB::beginTransaction();
    }
})->with(['null' => [null], 'blank' => [" \u{00a0}\u{3000}"]]);
