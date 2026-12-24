<?php

use App\Models\Budget;
use App\Models\Expense;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('payment upgrade preserves populated historical rows and refuses loss of recorded payments', function () {
    $migration = require database_path('migrations/2026_11_03_094204_add_paid_amount_to_expenses_table.php');
    DB::rollBack();
    $budget = Budget::factory()->create();
    $expense = Expense::factory()->for($budget)->create(['amount' => '999999999999999', 'payment_status' => 'legacy-paid', 'notes' => 'Historical notes']);
    $before = (array) DB::table('expenses')->find($expense->id);
    try {
        $migration->down();
        expect(Schema::hasColumn('expenses', 'paid_amount'))->toBeFalse();
        $migration->up();
        expect((array) DB::table('expenses')->find($expense->id))->toEqual($before);
        $column = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('table_name', 'expenses')->where('column_name', 'paid_amount')->first();
        expect($column->COLUMN_TYPE)->toBe('decimal(15,0)');
        expect($column->IS_NULLABLE)->toBe('YES');
        expect($column->COLUMN_DEFAULT)->toBeNull();
        DB::table('expenses')->where('id', $expense->id)->update(['paid_amount' => '0']);
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'recorded Expense payments');
        expect(fn () => DB::table('expenses')->where('id', $expense->id)->update(['paid_amount' => '-1']))->toThrow(QueryException::class);
        expect(fn () => DB::table('expenses')->where('id', $expense->id)->update(['paid_amount' => '999999999999999', 'amount' => '1']))->toThrow(QueryException::class);
    } finally {
        DB::table('expenses')->where('id', $expense->id)->delete();
        if (! Schema::hasColumn('expenses', 'paid_amount')) {
            $migration->up();
        }
        $budget->delete();
        $budget->budgetCategory->delete();
        $budget->wedding->forceDelete();
        DB::beginTransaction();
    }
});
