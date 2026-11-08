<?php

use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendors;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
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

test('Vendor deletion serializes independent Expense and Appointment association writers without orphan references', function (string $writer, bool $deleteWins, bool $bulk) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create(['vendor_name' => 'Snapshot']);
    $budget = Budget::factory()->for($wedding)->create();
    $second = $bulk ? WeddingVendor::factory()->for($wedding)->for($vendor->budgetCategory)->create() : null;
    $categoryIds = [$vendor->budget_category_id, $budget->budget_category_id];
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter([$deleteWins ? $writer : ($bulk ? 'bulk-delete' : 'delete'), $user->id, $wedding->id, $vendor->id, ! $deleteWins && $bulk ? $second->id : $budget->id]);
        if ($deleteWins) {
            if ($bulk) {
                app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => [(string) $vendor->id, (string) $second->id], 'confirmed' => true]);
            } else {
                app(DeleteWeddingVendor::class)->handle($user, $vendor, ['confirmed' => true]);
            }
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
})->with(['expense', 'appointment'])->with(['association first' => [false], 'deletion first' => [true]])->with(['single' => [false], 'bulk' => [true]]);

test('deletion rejects a foreign Expense graph without waiting for its locked Budget', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $foreignBudget = Budget::factory()->create();
    $foreignWedding = $foreignBudget->wedding;
    $expense = Expense::factory()->for($foreignBudget)->for($vendor)->create();
    $before = $expense->fresh()->getAttributes();
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($foreignWedding->id);
        Budget::query()->lockForUpdate()->findOrFail($foreignBudget->id);
        $process = waitingVendorWriter(['delete', $user->id, $wedding->id, $vendor->id]);
        $deadline = hrtime(true) + 5_000_000_000;
        while ($process->isRunning() && hrtime(true) < $deadline) {
            usleep(1000);
        }

        expect($process->isRunning())->toBeFalse('Deletion waited on a foreign Budget before rejecting its scope.');
        expect($process->getExitCode())->toBe(0);
        expect($process->getOutput())->toContain('RESULT:validation');
        expect($expense->fresh()->getAttributes())->toBe($before);
        $this->assertModelExists($vendor);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $process?->stop();
        $expense->delete();
        $foreignBudget->delete();
        $vendor->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        BudgetCategory::query()->whereIn('id', [$vendor->budget_category_id, $foreignBudget->budget_category_id])->delete();
        $wedding->forceDelete();
        $foreignWedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});

test('deletion rejects corrupt recurrence scope before waiting for foreign aggregates', function (bool $foreignGroup) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    $foreign = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $group = RecurrenceGroup::factory()->for($foreignGroup ? $foreign : $wedding)->create();
    $linked = Appointment::factory()->for($wedding)->for($vendor)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 1]);
    $sibling = $foreignGroup ? null : Appointment::factory()->for($foreign)->create(['recurrence_group_id' => $group->id, 'recurrence_sequence' => 2]);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($foreign->id);
        if ($foreignGroup) {
            RecurrenceGroup::query()->lockForUpdate()->findOrFail($group->id);
        } else {
            Appointment::query()->lockForUpdate()->findOrFail($sibling->id);
        }
        $process = waitingVendorWriter(['delete', $user->id, $wedding->id, $vendor->id]);
        $deadline = hrtime(true) + 5_000_000_000;
        while ($process->isRunning() && hrtime(true) < $deadline) {
            usleep(1000);
        }

        expect($process->isRunning())->toBeFalse('Deletion traversed a corrupt foreign recurrence scope.');
        expect($process->getExitCode())->toBe(0);
        expect($process->getOutput())->toContain('RESULT:validation');
        $this->assertModelExists($vendor);
        $this->assertModelExists($linked);
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $process?->stop();
        $linked->delete();
        $sibling?->delete();
        $group->delete();
        $vendor->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        BudgetCategory::query()->whereKey($vendor->budget_category_id)->delete();
        $wedding->forceDelete();
        $foreign->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['foreign group' => [true], 'foreign sibling' => [false]]);

test('overlapping bulk writers observe the committed target set and current authority', function (string $scenario) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendors = WeddingVendor::factory()->count(3)->for($wedding)->for($category)->create();
    $replacement = $scenario === 'category' ? BudgetCategory::factory()->custom($wedding)->create() : null;
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter(['bulk-delete', $user->id, $wedding->id, $vendors[1]->id, $vendors[2]->id]);
        if ($scenario === 'bulk') {
            app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => [(string) $vendors[0]->id, (string) $vendors[1]->id], 'confirmed' => true]);
        } elseif ($scenario === 'single') {
            app(DeleteWeddingVendor::class)->handle($user, $vendors[1], ['confirmed' => true]);
        } elseif ($scenario === 'category') {
            app(UpdateWeddingVendor::class)->handle($user, $vendors[1], ['budget_category_id' => $replacement->id]);
        } elseif ($scenario === 'revoked') {
            WeddingMember::query()->where('user_id', $user->id)->delete();
        } else {
            Wedding::query()->whereKey($wedding->id)->update(['status' => 'Cancelled']);
        }
        DB::commit();
        $process->wait();

        expect($process->getExitCode())->toBe(0);
        expect($process->getOutput())->toContain('RESULT:'.($scenario === 'category' ? 'success' : (in_array($scenario, ['bulk', 'single'], true) ? 'validation' : 'forbidden')));
        if ($scenario === 'category') {
            $this->assertModelMissing($vendors[2]);
            $this->assertModelExists($replacement);
        } else {
            $this->assertModelExists($vendors[2]);
        }
        $this->assertDatabaseCount('wedding_vendors', match ($scenario) {
            'bulk', 'category' => 1, 'single' => 2, default => 3
        });
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $replacement?->delete();
        $category->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['bulk', 'single', 'revoked', 'cancelled', 'category']);

test('bulk deletion serializes existing Expense and Appointment updates without partial associations', function (string $writer, bool $deleteWins) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $category = BudgetCategory::factory()->custom($wedding)->create();
    $vendors = WeddingVendor::factory()->count(2)->for($wedding)->for($category)->create(['vendor_name' => 'Current Vendor snapshot']);
    $budget = Budget::factory()->for($wedding)->for($category)->create();
    $expense = Expense::factory()->for($budget)->create(['vendor_name' => 'Manual history', 'paid_amount' => '0']);
    $appointment = Appointment::factory()->for($wedding)->create();
    $before = $expense->fresh()->getAttributes();
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $arguments = $deleteWins
            ? [$writer.'-update', $user->id, $wedding->id, $vendors[0]->id, $budget->id, $writer === 'expense' ? $expense->id : $appointment->id]
            : ['bulk-delete', $user->id, $wedding->id, $vendors[0]->id, $vendors[1]->id];
        $process = waitingVendorWriter($arguments);
        if ($deleteWins) {
            app(DeleteWeddingVendors::class)->handle($user, $wedding, ['ids' => $vendors->map(fn (WeddingVendor $vendor): string => (string) $vendor->id)->all(), 'confirmed' => true]);
        } elseif ($writer === 'expense') {
            app(UpdateExpense::class)->handle($user, $expense, ['wedding_vendor_id' => $vendors[0]->id]);
        } else {
            app(UpdateAppointment::class)->handle($user, $appointment, ['wedding_vendor_id' => $vendors[0]->id]);
        }
        DB::commit();
        $process->wait();

        expect($process->getExitCode())->toBe(0);
        expect($process->getOutput())->toContain('RESULT:'.($deleteWins ? 'validation' : 'success'));
        $this->assertDatabaseCount('wedding_vendors', 0);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('appointments', ! $deleteWins && $writer === 'appointment' ? 0 : 1);
        expect($expense->fresh()->getAttributes())->toBe([...$before, 'vendor_name' => ! $deleteWins && $writer === 'expense' ? 'Current Vendor snapshot' : 'Manual history']);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        Appointment::query()->where('wedding_id', $wedding->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $category->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['expense', 'appointment'])->with(['update first' => [false], 'deletion first' => [true]]);
