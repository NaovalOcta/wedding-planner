<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function createFinancialWedding(): int
{
    return (int) DB::table('weddings')->insertGetId([
        'wedding_name' => 'Rani and Dimas Wedding',
        'bride_name' => 'Rani',
        'groom_name' => 'Dimas',
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-12',
        'rsvp_deadline_days_before' => 14,
        'onboarding_status' => 'not_started',
        'venue' => 'Gedung Serbaguna',
        'address' => 'Jl. Mawar No. 1',
        'city' => 'Jakarta',
    ]);
}

function createFinancialBudgetCategory(): int
{
    return (int) DB::table('budget_categories')->insertGetId([
        'name' => 'Venue',
    ]);
}

function createFinancialBudget(int $weddingId, int $budgetCategoryId): int
{
    return (int) DB::table('budgets')->insertGetId([
        'wedding_id' => $weddingId,
        'budget_category_id' => $budgetCategoryId,
        'estimated_amount' => 25000000,
        'currency' => 'idr',
        'name' => 'Sewa Gedung',
    ]);
}

function financialColumn(string $table, string $column): object
{
    return DB::table('information_schema.columns')
        ->selectRaw('DATA_TYPE as data_type, COLUMN_TYPE as column_type, IS_NULLABLE as is_nullable, COLUMN_DEFAULT as column_default, EXTRA as extra')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', $table)
        ->where('column_name', $column)
        ->firstOrFail();
}

test('uses the dedicated MySQL testing database', function () {
    expect(app()->environment('testing'))->toBeTrue();
    expect(config('database.default'))->toBe('mysql');
    expect(DB::getDatabaseName())->toBe('wedding_planner_testing');
});

test('runs financial migrations in dependency order', function () {
    $migrations = [
        '2026_09_11_025417_create_weddings_table',
        '2026_09_11_025418_create_budget_categories_table',
        '2026_09_11_071457_create_budgets_table',
        '2026_09_11_071458_create_expenses_table',
        '2026_10_03_142609_update_expense_fields_for_budget_management',
    ];

    $executedMigrations = DB::table('migrations')
        ->whereIn('migration', $migrations)
        ->orderBy('id')
        ->pluck('migration')
        ->all();

    expect($executedMigrations)->toBe($migrations);
    expect(Schema::hasTable('budgets'))->toBeTrue();
    expect(Schema::hasTable('expenses'))->toBeTrue();
});

test('creates the approved financial column types and nullability', function () {
    $expectedColumns = [
        'budgets' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'wedding_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'budget_category_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'estimated_amount' => ['decimal', 'decimal(15,0)', 'NO', ''],
            'currency' => ['varchar', 'varchar(255)', 'NO', ''],
            'name' => ['varchar', 'varchar(255)', 'NO', ''],
            'notes' => ['text', 'text', 'YES', ''],
        ],
        'expenses' => [
            'id' => ['bigint', 'bigint unsigned', 'NO', 'auto_increment'],
            'budget_id' => ['bigint', 'bigint unsigned', 'NO', ''],
            'vendor_name' => ['varchar', 'varchar(255)', 'YES', ''],
            'description' => ['text', 'text', 'NO', ''],
            'notes' => ['text', 'text', 'YES', ''],
            'amount' => ['decimal', 'decimal(15,0)', 'NO', ''],
            'expense_date' => ['date', 'date', 'NO', ''],
            'payment_status' => ['varchar', 'varchar(255)', 'YES', ''],
        ],
    ];

    foreach ($expectedColumns as $table => $columns) {
        foreach ($columns as $column => [$dataType, $columnType, $nullable, $extra]) {
            $actual = financialColumn($table, $column);

            expect($actual->data_type)->toBe($dataType);
            expect($actual->column_type)->toBe($columnType);
            expect($actual->is_nullable)->toBe($nullable);
            expect($actual->column_default)->toBeNull();
            expect($actual->extra)->toBe($extra);
        }
    }
});

test('creates approved primary keys, foreign keys, and referential actions', function () {
    $primaryKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['budgets', 'expenses'])
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('table_name')
        ->get()
        ->mapWithKeys(fn (object $key): array => [$key->table_name => $key->column_name])
        ->all();
    $foreignKeys = DB::table('information_schema.key_column_usage')
        ->selectRaw('TABLE_NAME as table_name, COLUMN_NAME as column_name, CONSTRAINT_NAME as constraint_name, REFERENCED_TABLE_NAME as referenced_table_name, REFERENCED_COLUMN_NAME as referenced_column_name')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['budgets', 'expenses'])
        ->whereNotNull('referenced_table_name')
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();
    $deleteRules = DB::table('information_schema.referential_constraints')
        ->selectRaw('CONSTRAINT_NAME as constraint_name, DELETE_RULE as delete_rule')
        ->where('constraint_schema', DB::getDatabaseName())
        ->whereIn('table_name', ['budgets', 'expenses'])
        ->pluck('delete_rule', 'constraint_name');

    expect($primaryKeys)->toBe([
        'budgets' => 'id',
        'expenses' => 'id',
    ]);
    expect($foreignKeys->map(fn (object $key): array => [
        $key->table_name,
        $key->column_name,
        $key->referenced_table_name,
        $key->referenced_column_name,
        $deleteRules->get($key->constraint_name),
    ])->all())->toBe([
        ['budgets', 'budget_category_id', 'budget_categories', 'id', 'RESTRICT'],
        ['budgets', 'wedding_id', 'weddings', 'id', 'RESTRICT'],
        ['expenses', 'budget_id', 'budgets', 'id', 'CASCADE'],
        ['expenses', 'wedding_vendor_id', 'wedding_vendors', 'id', 'SET NULL'],
    ]);
});

test('rejects invalid foreign keys and missing required financial values', function () {
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    expect(fn () => DB::table('budgets')->insert([
        'wedding_id' => 999999,
        'budget_category_id' => $budgetCategoryId,
        'estimated_amount' => 25000000,
        'currency' => 'idr',
        'name' => 'Sewa Gedung',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('budgets')->insert([
        'wedding_id' => $weddingId,
        'budget_category_id' => 999999,
        'estimated_amount' => 25000000,
        'currency' => 'idr',
        'name' => 'Sewa Gedung',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('expenses')->insert([
        'budget_id' => 999999,
        'vendor_name' => 'Vendor A',
        'description' => 'Uang muka gedung',
        'amount' => 5000000,
        'expense_date' => '2027-01-15',
        'payment_status' => 'paid',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('budgets')->insert([
        'wedding_id' => $weddingId,
        'budget_category_id' => $budgetCategoryId,
        'estimated_amount' => 25000000,
        'name' => 'Sewa Gedung',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('expenses')->insert([
        'budget_id' => $budgetId,
        'amount' => 5000000,
        'expense_date' => '2027-01-15',
        'payment_status' => 'paid',
    ]))->toThrow(QueryException::class);
});

test('allows budget notes to be null', function () {
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    $this->assertDatabaseHas('budgets', [
        'id' => $budgetId,
        'notes' => null,
    ]);
});

test('rejects deletion of referenced financial parents', function () {
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    DB::table('expenses')->insert([
        'budget_id' => $budgetId,
        'vendor_name' => 'Vendor A',
        'description' => 'Uang muka gedung',
        'amount' => 5000000,
        'expense_date' => '2027-01-15',
        'payment_status' => 'paid',
    ]);

    expect(fn () => DB::table('weddings')->where('id', $weddingId)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('budget_categories')->where('id', $budgetCategoryId)->delete())->toThrow(QueryException::class);
    DB::table('budgets')->where('id', $budgetId)->delete();
    $this->assertDatabaseMissing('expenses', ['budget_id' => $budgetId]);
});

test('does not add unapproved financial columns', function () {
    $expectedColumns = [
        'budget_categories' => ['id', 'name', 'wedding_id', 'category_scope_id'],
        'budgets' => ['id', 'wedding_id', 'budget_category_id', 'estimated_amount', 'currency', 'name', 'notes'],
        'expenses' => ['id', 'budget_id', 'vendor_name', 'description', 'notes', 'amount', 'expense_date', 'payment_status', 'wedding_vendor_id', 'paid_amount'],
    ];

    foreach ($expectedColumns as $table => $columns) {
        $actualColumns = DB::table('information_schema.columns')
            ->selectRaw('COLUMN_NAME as column_name')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();

        expect($actualColumns)->toBe($columns);
    }
});

test('allows plain text vendors and nullable expense fields without a vendor record', function () {
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    $expenseId = DB::table('expenses')->insertGetId([
        'budget_id' => $budgetId,
        'vendor_name' => str_repeat('A', 255),
        'description' => 'Catering invoice',
        'amount' => 5000000,
        'expense_date' => '2027-01-15',
    ]);

    $this->assertDatabaseHas('expenses', [
        'id' => $expenseId,
        'vendor_name' => str_repeat('A', 255),
        'description' => 'Catering invoice',
        'description' => 'Catering invoice',
        'notes' => null,
        'payment_status' => null,
    ]);
});

test('rejects missing expense purposes even when vendor names are optional', function () {
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    expect(fn () => DB::table('expenses')->insert([
        'budget_id' => $budgetId,
        'vendor_name' => null,
        'amount' => 5000000,
        'expense_date' => '2027-01-15',
    ]))->toThrow(QueryException::class);
});

test('upgrades empty expenses and refuses unsafe populated upgrades and rollbacks', function () {
    $migration = require database_path('migrations/2026_10_03_142609_update_expense_fields_for_budget_management.php');

    /** MySQL DDL commits implicitly; isolate this migration check from RefreshDatabase's transaction. */
    DB::rollBack();
    $weddingId = createFinancialWedding();
    $budgetCategoryId = createFinancialBudgetCategory();
    $budgetId = createFinancialBudget($weddingId, $budgetCategoryId);

    $vendorExpenseMigration = require database_path('migrations/2026_10_17_072739_link_expenses_to_wedding_vendors.php');
    try {
        $vendorExpenseMigration->down();
        $migration->down();
        $expenseId = DB::table('expenses')->insertGetId([
            'budget_id' => $budgetId,
            'description' => 'Legacy catering invoice',
            'amount' => 5000000,
            'expense_date' => '2027-01-15',
            'payment_status' => 'legacy-value',
        ]);

        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'An approved vendor backfill decision is required.');
        expect(Schema::hasColumn('expenses', 'vendor_name'))->toBeFalse();
        expect(Schema::hasColumn('expenses', 'notes'))->toBeFalse();
        expect(financialColumn('expenses', 'description')->is_nullable)->toBe('NO');
        expect(financialColumn('expenses', 'payment_status')->is_nullable)->toBe('NO');
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'description' => 'Legacy catering invoice',
            'amount' => 5000000,
            'payment_status' => 'legacy-value',
        ]);

        DB::table('expenses')->where('id', $expenseId)->delete();
        $migration->up();
        $expenseId = DB::table('expenses')->insertGetId([
            'budget_id' => $budgetId,
            'vendor_name' => 'Vendor A',
            'amount' => 5000000,
            'expense_date' => '2027-01-15',
            'description' => null,
            'notes' => 'Transfer tahap pertama',
            'payment_status' => 'legacy-value',
        ]);

        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Cannot roll back the expense contract while expenses exist.');
        expect(financialColumn('expenses', 'description')->is_nullable)->toBe('YES');
        expect(financialColumn('expenses', 'payment_status')->is_nullable)->toBe('YES');
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'vendor_name' => 'Vendor A',
            'description' => null,
            'notes' => 'Transfer tahap pertama',
            'payment_status' => 'legacy-value',
        ]);
    } finally {
        DB::table('expenses')->where('budget_id', $budgetId)->delete();

        if (! Schema::hasColumn('expenses', 'vendor_name')) {
            $migration->up();
        }

        $vendorExpenseMigration->up();
        DB::table('budgets')->where('id', $budgetId)->delete();
        DB::table('budget_categories')->where('id', $budgetCategoryId)->delete();
        DB::table('weddings')->where('id', $weddingId)->delete();
        DB::beginTransaction();
    }
});
