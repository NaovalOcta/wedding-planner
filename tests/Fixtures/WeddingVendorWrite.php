<?php

use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\Expenses\CreateExpense;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\ResolveWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$case = new class('vendorConcurrencyWorker') extends TestCase {};
$app = $case->createApplication();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
$user = User::query()->findOrFail((int) $argv[2]);
$wedding = Wedding::query()->findOrFail((int) $argv[3]);
$id = (int) $argv[4];
DB::connection()->beforeExecuting(function (string $sql): void {
    if (str_contains(strtolower($sql), '`weddings`') && str_contains(strtolower($sql), 'for update')) {
        echo "ATTEMPT\n";
        flush();
    }
});
try {
    match ($argv[1]) {
        'create' => app(CreateWeddingVendor::class)->handle($user, $wedding, ['vendor_name' => 'Concurrent vendor', 'budget_category_id' => $id]),
        'update' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['notes' => 'Concurrent note']),
        'reassign' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['budget_category_id' => (int) $argv[5]]),
        'delete' => app(DeleteWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['confirmed' => true]),
        'category-delete' => app(DeleteBudgetCategory::class)->handle($user, BudgetCategory::query()->findOrFail($id)),
        'expense' => app(CreateExpense::class)->handle($user, Budget::query()->findOrFail((int) $argv[5]), ['wedding_vendor_id' => $id, 'description' => 'Concurrent invoice', 'amount' => 100, 'expense_date' => '2027-01-15']),
        'appointment' => DB::transaction(function () use ($user, $wedding, $id): void {
            $vendor = app(ResolveWeddingVendor::class)->handle($user, $wedding, $id);
            Appointment::factory()->for($wedding)->for($vendor)->create();
        }),
    };
    echo "RESULT:success\n";
} catch (ValidationException) {
    echo "RESULT:validation\n";
} catch (AuthorizationException) {
    echo "RESULT:forbidden\n";
} catch (ModelNotFoundException) {
    echo "RESULT:missing\n";
} catch (QueryException $exception) {
    echo 'RESULT:database-error:'.($exception->errorInfo[0] ?? $exception->getCode()).':'.($exception->errorInfo[1] ?? 0)."\n";
    exit(1);
} catch (Throwable $exception) {
    echo 'RESULT:error:'.get_class($exception)."\n";
    exit(1);
}
