<?php

use App\Actions\Appointments\CreateAppointment;
use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\Expenses\CreateExpense;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** @param list<int|string> $arguments */
function waitingVendorWriter(array $arguments): Process
{
    $process = new Process([PHP_BINARY, base_path('tests/Fixtures/WeddingVendorWrite.php'), ...array_map(strval(...), $arguments)], base_path(), [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'wedding_planner_testing', 'DB_URL' => '',
    ]);
    $workerOutput = '';
    $process->setTimeout(30)->start(function (string $type, string $chunk) use (&$workerOutput): void {
        $workerOutput .= $chunk;
    });
    $deadline = hrtime(true) + 15_000_000_000;
    while (! str_contains($workerOutput, 'ATTEMPT')) {
        $running = $process->isRunning();
        if ((! $running && ! str_contains($workerOutput, 'ATTEMPT')) || hrtime(true) > $deadline) {
            $process->stop();
            throw new RuntimeException('Independent writer did not reach the Wedding lock: '.$workerOutput);
        }
        usleep(1000);
    }

    return $process;
}

test('independent Vendor writers revalidate category membership and latest state after waiting for the Wedding lock', function (string $scenario) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $otherCategory = BudgetCategory::factory()->custom($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->for($otherCategory)->create();
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $arguments = match ($scenario) {
            'category-create' => ['create', $user->id, $wedding->id, $category->id],
            'category-reassign' => ['reassign', $user->id, $wedding->id, $vendor->id, $category->id],
            'category-revoked' => ['category-delete', $user->id, $wedding->id, $category->id],
            default => ['update', $user->id, $wedding->id, $vendor->id],
        };
        $process = waitingVendorWriter($arguments);
        if (in_array($scenario, ['category-create', 'category-reassign'], true)) {
            app(DeleteBudgetCategory::class)->handle($user, $category);
        } elseif ($scenario === 'cancelled') {
            Wedding::query()->whereKey($wedding->id)->update(['status' => 'Cancelled']);
        } elseif (in_array($scenario, ['revoked', 'category-revoked'], true)) {
            WeddingMember::query()->where('user_id', $user->id)->delete();
        } else {
            app(UpdateWeddingVendor::class)->handle($user, $vendor, ['budget_category_id' => $category->id]);
        }
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:'.match ($scenario) {
            'revoked', 'category-revoked', 'cancelled' => 'forbidden', 'latest' => 'success', default => 'validation',
        });
        if ($scenario === 'latest') {
            expect($vendor->fresh()->budget_category_id)->toBe($category->id);
            expect($vendor->fresh()->notes)->toBe('Concurrent note');
        } else {
            expect($vendor->fresh()->notes)->toBeNull();
        }
        $this->assertDatabaseCount('wedding_vendors', 1);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        BudgetCategory::query()->whereIn('id', [$category->id, $otherCategory->id])->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['category-create', 'category-reassign', 'revoked', 'category-revoked', 'cancelled', 'latest']);

test('Vendor deletion serializes independent Expense and Appointment association writers without orphan references', function (string $writer, bool $deleteWins) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Snapshot']);
    $budget = Budget::factory()->for($wedding)->create();
    $categoryIds = [$vendor->budget_category_id, $budget->budget_category_id];
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter([$deleteWins ? $writer : 'delete', $user->id, $wedding->id, $vendor->id, $budget->id]);
        if ($deleteWins) {
            app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
        } elseif ($writer === 'expense') {
            app(CreateExpense::class)->handle($user, $budget, ['paid_amount' => '0', 'wedding_vendor_id' => $vendor->id, 'amount' => 100, 'expense_date' => '2027-01-15', 'description' => 'Concurrent invoice']);
        } else {
            app(CreateAppointment::class)->handle($user, $wedding, ['wedding_vendor_id' => $vendor->id, 'title' => 'Concurrent consultation', 'location' => 'Venue', 'appointment_date' => '2027-01-15', 'start_time' => '10:00:00', 'duration' => 60]);
        }
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        expect($process->getOutput())->toContain('RESULT:'.($deleteWins ? 'validation' : 'success'));
        $this->assertModelMissing($vendor);
        $this->assertDatabaseCount('appointments', 0);
        if ($writer === 'expense' && ! $deleteWins) {
            $this->assertDatabaseHas('expenses', ['budget_id' => $budget->id, 'wedding_vendor_id' => null, 'vendor_name' => 'Snapshot', 'amount' => '100']);
        } else {
            $this->assertDatabaseCount('expenses', 0);
        }
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Appointment::query()->where('wedding_id', $wedding->id)->delete();
        RecurrenceGroup::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        BudgetCategory::query()->whereIn('id', $categoryIds)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['expense', 'appointment'])->with(['association first' => [false], 'deletion first' => [true]]);
