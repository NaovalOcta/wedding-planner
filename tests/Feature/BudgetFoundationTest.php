<?php

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonImmutable;
use Database\Seeders\BudgetCategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

test('financial models preserve exact amounts and their owning relationships', function () {
    $wedding = Wedding::factory()->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $global = BudgetCategory::factory()->create();
    $budget = Budget::factory()->for($wedding)->for($category)->create(['estimated_amount' => '999999999999999']);
    $expense = Expense::factory()->for($budget)->create(['amount' => '999999999999999']);

    expect($budget->fresh()->estimated_amount)->toBe('999999999999999');
    expect($expense->fresh()->amount)->toBe('999999999999999');
    expect($expense->expense_date)->toBeInstanceOf(CarbonImmutable::class);
    expect($budget->wedding->is($wedding))->toBeTrue();
    expect($budget->budgetCategory->is($category))->toBeTrue();
    expect($expense->budget->is($budget))->toBeTrue();
    expect($category->wedding->is($wedding))->toBeTrue();
    expect($category->budgets->modelKeys())->toBe([$budget->id]);
    expect($budget->expenses->modelKeys())->toBe([$expense->id]);
    expect($wedding->budgets->modelKeys())->toBe([$budget->id]);
    expect($wedding->budgetCategories->modelKeys())->toBe([$category->id]);
    expect(BudgetCategory::availableFor($wedding)->pluck('id')->all())->toContain($category->id, $global->id);
    expect($category->toArray())->not->toHaveKey('category_scope_id');
});

test('seeds exactly eighteen global categories idempotently and preserves custom categories', function () {
    $custom = BudgetCategory::factory()->custom(Wedding::factory()->create())->create(['name' => 'Venue']);

    $this->seed(BudgetCategorySeeder::class);
    $ids = BudgetCategory::query()->whereNull('wedding_id')->pluck('id')->all();
    $this->seed(BudgetCategorySeeder::class);

    expect(BudgetCategory::query()->whereNull('wedding_id')->pluck('id')->all())->toBe($ids);
    expect(BudgetCategory::query()->whereNull('wedding_id')->pluck('name')->sort()->values()->all())
        ->toBe(collect(['Venue', 'Katering', 'Dekorasi', 'Dokumentasi', 'Make Up', 'Busana', 'Hiburan',
            'MC', 'Wedding Organizer', 'Undangan', 'Souvenir', 'Lainnya', 'Florist', 'Cincin',
            'Administrasi', 'Prewedding', 'Mahar', 'Akomodasi'])->sort()->values()->all());
    $this->assertModelExists($custom);
    $this->assertDatabaseCount('budget_categories', 19);
});

test('database uniqueness separates case and Wedding namespaces including globals', function () {
    $wedding = Wedding::factory()->create();
    BudgetCategory::factory()->create(['name' => 'Venue']);
    BudgetCategory::factory()->create(['name' => 'venue']);
    BudgetCategory::factory()->custom($wedding)->create(['name' => 'Transportasi']);
    BudgetCategory::factory()->custom(Wedding::factory()->create())->create(['name' => 'Transportasi']);

    expect(fn () => BudgetCategory::factory()->create(['name' => 'Venue']))->toThrow(QueryException::class);
    expect(fn () => BudgetCategory::factory()->custom($wedding)->create(['name' => 'Transportasi']))->toThrow(QueryException::class);
    expect(fn () => DB::table('budget_categories')->insert(['name' => 'Invalid', 'wedding_id' => 999999999]))->toThrow(QueryException::class);
    expect(fn () => $wedding->forceDelete())->toThrow(QueryException::class);
});

test('direct category deletion and Budget deletion are restricted while Expenses exist', function () {
    $budget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create();
    $category = $budget->budgetCategory;

    expect(fn () => $category->delete())->toThrow(QueryException::class);
    expect(fn () => $budget->delete())->toThrow(QueryException::class);
    $this->assertModelExists($expense);
    $this->assertModelExists($category);

    $expense->delete();
    $budget->delete();
    $this->assertModelExists($category);
});

test('permanent account deletion cleans only owned custom categories and financial descendants', function (bool $automatic) {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $owned = Wedding::factory()->create();
    $joined = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    WeddingMember::factory()->for($user)->for($joined)->create();
    $global = BudgetCategory::factory()->create();
    $custom = BudgetCategory::factory()->custom($owned)->create();
    $foreignCategory = BudgetCategory::factory()->custom($joined)->create();
    $ownedBudget = Budget::factory()->for($owned)->for($custom)->create();
    $ownedExpense = Expense::factory()->for($ownedBudget)->create();
    $foreignBudget = Budget::factory()->for($joined)->for($foreignCategory)->create();
    $foreignExpense = Expense::factory()->for($foreignBudget)->create();

    if ($automatic) {
        expect(app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at')))->toBeTrue();
    } else {
        app(PermanentlyDeleteAccount::class)->handle($user);
    }

    $this->assertModelMissing($user);
    $this->assertModelMissing($owned);
    $this->assertModelMissing($custom);
    $this->assertModelMissing($ownedBudget);
    $this->assertModelMissing($ownedExpense);
    $this->assertModelExists($global);
    $this->assertModelExists($joined);
    $this->assertModelExists($foreignCategory);
    $this->assertModelExists($foreignBudget);
    $this->assertModelExists($foreignExpense);
})->with(['manual' => [false], 'automatic' => [true]]);

test('corrupt category ownership prevents account deletion without destroying financial data', function (bool $automatic) {
    $user = User::factory()->deactivatedAt(now()->subDays(31))->create();
    $owned = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($owned)->create();
    $custom = BudgetCategory::factory()->custom($owned)->create();
    $foreignBudget = Budget::factory()->for($custom)->create();
    $expense = Expense::factory()->for($foreignBudget)->create();

    expect(fn () => $automatic
        ? app(PermanentlyDeleteAccount::class)->handleAutomatically($user->id, $user->getRawOriginal('deactivated_at'))
        : app(PermanentlyDeleteAccount::class)->handle($user))->toThrow(ValidationException::class);

    $this->assertModelExists($user);
    $this->assertModelExists($owned);
    $this->assertModelExists($custom);
    $this->assertModelExists($foreignBudget);
    $this->assertModelExists($expense);
})->with(['manual' => [false], 'automatic' => [true]]);

test('category forward upgrade refuses ambiguous legacy rows before altering schema', function () {
    $migration = require database_path('migrations/2026_10_04_075019_add_wedding_scope_to_budget_categories.php');
    DB::rollBack();
    $categoryId = null;

    try {
        $migration->down();
        $categoryId = DB::table('budget_categories')->insertGetId(['name' => 'Legacy']);
        expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'approved mapping');
        expect(Schema::hasColumn('budget_categories', 'wedding_id'))->toBeFalse();
        $this->assertDatabaseHas('budget_categories', ['id' => $categoryId, 'name' => 'Legacy']);
        DB::table('budget_categories')->where('id', $categoryId)->delete();
        $migration->up();
        $this->assertDatabaseCount('budget_categories', 0);
    } finally {
        if ($categoryId !== null) {
            DB::table('budget_categories')->where('id', $categoryId)->delete();
        }
        if (! Schema::hasColumn('budget_categories', 'wedding_id')) {
            $migration->up();
        }
        DB::beginTransaction();
    }
});

test('category rollback refuses to erase persisted custom ownership', function () {
    $wedding = Wedding::factory()->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $migration = require database_path('migrations/2026_10_04_075019_add_wedding_scope_to_budget_categories.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'ownership must be preserved');

    $this->assertDatabaseHas('budget_categories', ['id' => $category->id, 'wedding_id' => $wedding->id]);
    expect(DB::table('budget_categories')->where('id', $category->id)->value('category_scope_id'))->toBe($wedding->id);
});

test('Expense cascade forward upgrade preserves existing vendor money and inactive payment data', function () {
    $migration = require database_path('migrations/2026_10_04_075021_cascade_expenses_on_budget_deletion.php');
    $enforcement = require database_path('migrations/2026_12_19_060245_enforce_budget_vendor_financial_integrity.php');
    DB::rollBack();
    $budget = null;
    $category = null;
    $wedding = null;

    try {
        $enforcement->down();
        $migration->down();
        $budget = Budget::factory()->create();
        $category = $budget->budgetCategory;
        $wedding = $budget->wedding;
        $expense = Expense::factory()->for($budget)->create([
            'vendor_name' => 'Existing Vendor', 'amount' => '999999999999999',
            'description' => 'Preserved invoice', 'notes' => 'Preserve', 'payment_status' => 'legacy',
        ]);
        expect(fn () => $budget->delete())->toThrow(QueryException::class);

        $migration->up();

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id, 'vendor_name' => 'Existing Vendor', 'amount' => '999999999999999',
            'description' => 'Preserved invoice', 'notes' => 'Preserve', 'payment_status' => 'legacy',
        ]);
        $budget->delete();
        $this->assertModelMissing($expense);
        $this->assertModelExists($category);
    } finally {
        $migration->up();
        $enforcement->up();
        if ($budget !== null) {
            DB::table('budgets')->where('id', $budget->id)->delete();
        }
        $category?->delete();
        $wedding?->forceDelete();
        DB::beginTransaction();
    }
});
