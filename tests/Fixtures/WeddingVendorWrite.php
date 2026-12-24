<?php

use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\CreateWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendors;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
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
        'cancel' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['booking_status' => 'cancelled']),
        'price' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['agreed_price' => (string) $argv[5]]),
        'move' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['budget_id' => (string) $argv[5]]),
        'cancel-terminate' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), [
            'booking_status' => 'cancelled',
            'terminate_obligation' => true,
            'obligation_fingerprint' => (string) $argv[5],
            'idempotency_key' => (string) $argv[6],
        ]),
        'terminate-delete' => app(DeleteWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), [
            'confirmed' => true,
            'terminate_obligation' => true,
            'obligation_fingerprint' => (string) $argv[5],
            'idempotency_key' => (string) $argv[6],
        ]),
        'reassign' => app(UpdateWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['budget_category_id' => (int) $argv[5]]),
        'bulk-delete' => app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => [$argv[4], $argv[5]], 'confirmed' => true]),
        'delete' => app(DeleteWeddingVendor::class)->handle($user, WeddingVendor::query()->findOrFail($id), ['confirmed' => true]),
        'category-delete' => app(DeleteBudgetCategory::class)->handle($user, BudgetCategory::query()->findOrFail($id)),
        'expense-update' => app(UpdateExpense::class)->handle($user, Expense::query()->findOrFail((int) $argv[6]), ['wedding_vendor_id' => (string) $id]),
        'expense-delete' => app(DeleteExpense::class)->handle($user, Expense::query()->findOrFail($id)),
        'appointment-update' => app(UpdateAppointment::class)->handle($user, Appointment::query()->findOrFail((int) $argv[6]), ['wedding_vendor_id' => $id]),
        'expense' => app(CreateExpense::class)->handle($user, Budget::query()->findOrFail((int) $argv[5]), [
            'name' => 'Concurrent invoice',
            'paid_amount' => '0',
            'wedding_vendor_id' => $id,
            'description' => 'Concurrent invoice',
            'amount' => 100,
            'expense_date' => '2027-01-15',
        ]),
        'appointment' => app(CreateAppointment::class)->handle($user, $wedding, ['wedding_vendor_id' => $id, 'title' => 'Concurrent consultation', 'location' => 'Venue', 'appointment_date' => '2027-01-15', 'start_time' => '10:00:00', 'duration' => 60]),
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
