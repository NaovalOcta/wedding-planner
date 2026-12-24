<?php

use App\Actions\Budgets\DeleteBudgets;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$case = new class('budgetConcurrencyWorker') extends TestCase {};
$case->createApplication();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
$user = User::query()->findOrFail($argv[2]);
$wedding = Wedding::query()->findOrFail($argv[3]);
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), '`weddings`') && str_contains(strtolower($sql), 'for update')) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    match ($argv[1]) {
        'bulk' => app(DeleteBudgets::class)->handle($user, $wedding, array_slice($argv, 4)),
        'create' => app(CreateExpense::class)->handle($user, Budget::query()->findOrFail($argv[4]), [
            'name' => 'Concurrent invoice', 'description' => 'Concurrent invoice',
            'amount' => '100', 'paid_amount' => '0', 'expense_date' => '2027-01-15',
        ]),
        'update' => app(UpdateExpense::class)->handle($user, Expense::query()->findOrFail($argv[4]), ['amount' => '50']),
        'notes' => app(UpdateExpense::class)->handle($user, Expense::query()->findOrFail($argv[4]), ['notes' => 'Concurrent note']),
    };
    echo "RESULT:success\n";
} catch (ValidationException) {
    echo "RESULT:validation\n";
} catch (AuthorizationException) {
    echo "RESULT:forbidden\n";
} catch (ModelNotFoundException) {
    echo "RESULT:missing\n";
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception)."\n";
    exit(1);
}
