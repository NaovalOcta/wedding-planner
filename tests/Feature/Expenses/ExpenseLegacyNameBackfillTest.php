<?php

use App\Actions\Expenses\BackfillLegacyExpenseNames;
use App\Models\Budget;
use App\Models\Expense;
use Illuminate\Support\Facades\DB;

test('a meaningful legacy Description supplies the Name and is preserved unchanged', function () {
    $budget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create([
        'name' => '',
        'description' => '  Legacy catering invoice  ',
        'vendor_name' => 'Snapshot Vendor',
        'amount' => '123',
        'expense_date' => '2027-01-15',
    ]);

    app(BackfillLegacyExpenseNames::class)->handle($budget->wedding);
    expect($expense->fresh()->name)->toBe('');

    DB::transaction(fn () => app(BackfillLegacyExpenseNames::class)->handle($budget->wedding, apply: true));

    $expense->refresh();
    expect($expense->name)->toBe('Legacy catering invoice')
        ->and($expense->description)->toBe('  Legacy catering invoice  ')
        ->and($expense->vendor_name)->toBe('Snapshot Vendor')
        ->and($expense->amount)->toBe('123')
        ->and($expense->expense_date->toDateString())->toBe('2027-01-15');
});

test('blank and Unicode-space Descriptions use a stable administrative fallback', function (string $description) {
    $budget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create(['name' => '', 'description' => $description]);

    DB::transaction(fn () => app(BackfillLegacyExpenseNames::class)->handle($budget->wedding, apply: true));

    expect($expense->fresh()->name)->toBe('Pengeluaran lama #'.$expense->id);
})->with(['empty' => [''], 'spaces' => [" \t\n "], 'Unicode spaces' => ["\u{00a0}\u{3000}"]]);

test('long Unicode Descriptions are truncated safely to the column limit', function () {
    $budget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create([
        'name' => '',
        'description' => str_repeat('Undangan pernikahan adat panjang — ', 20),
    ]);

    DB::transaction(fn () => app(BackfillLegacyExpenseNames::class)->handle($budget->wedding, apply: true));

    $name = $expense->fresh()->name;
    expect(mb_strlen($name, 'UTF-8'))->toBe(255)
        ->and(mb_check_encoding($name, 'UTF-8'))->toBeTrue()
        ->and(str_contains($name, '�'))->toBeFalse();
});

test('Name backfill is idempotent and scoped to one Wedding', function () {
    $budget = Budget::factory()->create();
    $otherBudget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create(['name' => '', 'description' => 'Scoped invoice']);
    $foreign = Expense::factory()->for($otherBudget)->create(['name' => '', 'description' => 'Foreign invoice']);

    DB::transaction(fn () => app(BackfillLegacyExpenseNames::class)->handle($budget->wedding, apply: true));
    $retry = DB::transaction(fn (): array => app(BackfillLegacyExpenseNames::class)->handle($budget->wedding, apply: true));

    expect($expense->fresh()->name)->toBe('Scoped invoice')
        ->and($retry['classified'])->toBe(0)
        ->and($foreign->fresh()->name)->toBe('');
});
