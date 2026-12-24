<?php

use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Actions\BudgetCategories\DeleteBudgetCategory;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Actions\WeddingVendors\BuildVendorObligationFingerprint;
use App\Actions\WeddingVendors\DeleteWeddingVendor;
use App\Actions\WeddingVendors\DeleteWeddingVendors;
use App\Actions\WeddingVendors\UpdateWeddingVendor;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\VendorObligationResolution;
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
            app(CreateExpense::class)->handle($user, $budget, [
                'name' => 'Concurrent invoice',
                'paid_amount' => '0',
                'wedding_vendor_id' => (string) $vendor->id,
                'amount' => 100,
                'expense_date' => '2027-01-15',
                'description' => 'Concurrent invoice',
            ]);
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
        Expense::query()->where('budget_id', $budget->id)->delete();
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
            app(UpdateExpense::class)->handle($user, $expense, ['wedding_vendor_id' => (string) $vendors[0]->id]);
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

test('independent payment writer serializes with Vendor cancellation price and target writers', function (string $scenario) {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $otherBudget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => '100',
        'financial_sync_state' => 'enabled',
    ]);
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter(match ($scenario) {
            'cancel' => ['cancel', $user->id, $wedding->id, $vendor->id],
            'price' => ['price', $user->id, $wedding->id, $vendor->id, '150'],
            'move' => ['move', $user->id, $wedding->id, $vendor->id, $otherBudget->id],
        });
        app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '40']);
        DB::commit();
        $process->wait();

        expect($process->getExitCode())->toBe(0)
            ->and($process->getOutput())->toContain('RESULT:success')
            ->and($expense->fresh()->paid_amount)->toBe('40')
            ->and($expense->fresh()->payment_history_protected)->toBeTrue();
        if ($scenario === 'cancel') {
            expect($vendor->fresh()->booking_status->value)->toBe('cancelled');
        } elseif ($scenario === 'price') {
            expect($vendor->fresh()->agreed_price)->toBe('150')
                ->and($expense->fresh()->amount)->toBe('150');
        } else {
            expect($vendor->fresh()->budget_id)->toBe($otherBudget->id)
                ->and($expense->fresh()->budget_id)->toBe($otherBudget->id);
        }
        $this->assertDatabaseCount('wedding_vendors', 1);
        $this->assertDatabaseCount('expenses', 1);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->whereIn('budget_id', [$budget->id, $otherBudget->id])->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        Budget::query()->whereIn('id', [$budget->id, $otherBudget->id])->delete();
        VendorObligationResolution::query()->where('wedding_id_snapshot', $wedding->id)->delete();
        BudgetCategory::query()->whereIn('id', [$budget->budget_category_id, $otherBudget->budget_category_id])->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['cancel', 'price', 'move']);

test('independent payment writer serializes with Vendor deletion without losing history', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => '100',
        'financial_sync_state' => 'enabled',
    ]);
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter(['delete', $user->id, $wedding->id, $vendor->id]);
        app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '40']);
        DB::commit();
        $process->wait();

        expect($process->getExitCode())->toBe(0)
            ->and($process->getOutput())->toContain('RESULT:success');
        $this->assertModelMissing($vendor);
        expect($expense->fresh()->source->value)->toBe('historical_vendor_agreement')
            ->and($expense->fresh()->paid_amount)->toBe('40')
            ->and($expense->fresh()->payment_history_protected)->toBeTrue()
            ->and($expense->fresh()->wedding_vendor_id)->toBeNull()
            ->and($expense->fresh()->canonical_vendor_id)->toBeNull();
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        VendorObligationResolution::query()->where('wedding_id_snapshot', $wedding->id)->delete();
        BudgetCategory::query()->where('id', $budget->budget_category_id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});

test('independent payment writer serializes with Expense deletion without losing history', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'manual',
        'canonical_vendor_id' => null,
        'wedding_vendor_id' => null,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $process = waitingVendorWriter(['expense-delete', $user->id, $wedding->id, $expense->id]);
        app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '10']);
        DB::commit();
        $process->wait();

        expect($process->getExitCode())->toBe(0)
            ->and($process->getOutput())->toContain('RESULT:validation');
        expect($expense->fresh()->paid_amount)->toBe('10')
            ->and($expense->fresh()->payment_history_protected)->toBeTrue();
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        $budget->delete();
        BudgetCategory::query()->where('id', $budget->budget_category_id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});

test('concurrent exact termination replay performs one effective mutation and evidence write', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => '100',
        'financial_sync_state' => 'enabled',
    ]);
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense);
    $first = null;
    $second = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $first = waitingVendorWriter(['cancel-terminate', $user->id, $wedding->id, $vendor->id, $fingerprint, 'concurrent-replay']);
        $second = waitingVendorWriter(['cancel-terminate', $user->id, $wedding->id, $vendor->id, $fingerprint, 'concurrent-replay']);
        DB::commit();
        $first->wait();
        $second->wait();

        expect($first->getExitCode())->toBe(0)
            ->and($second->getExitCode())->toBe(0)
            ->and($first->getOutput())->toContain('RESULT:success')
            ->and($second->getOutput())->toContain('RESULT:success');
        $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
        $this->assertDatabaseCount('expenses', 0);
        expect($vendor->fresh()->booking_status->value)->toBe('cancelled');
    } finally {
        $first?->stop();
        $second?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        VendorObligationResolution::query()->where('wedding_id_snapshot', $wedding->id)->delete();
        BudgetCategory::query()->where('id', $budget->budget_category_id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});

test('concurrent conflicting termination replay keeps one mutation and rejects the mismatched binding', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => '100',
        'financial_sync_state' => 'enabled',
    ]);
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense);
    $first = null;
    $second = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $first = waitingVendorWriter(['cancel-terminate', $user->id, $wedding->id, $vendor->id, $fingerprint, 'concurrent-conflict']);
        $second = waitingVendorWriter(['cancel-terminate', $user->id, $wedding->id, $vendor->id, str_repeat('a', 64), 'concurrent-conflict']);
        DB::commit();
        $first->wait();
        $second->wait();

        $output = $first->getOutput().$second->getOutput();
        expect($first->getExitCode())->toBe(0)
            ->and($second->getExitCode())->toBe(0)
            ->and(substr_count($output, 'RESULT:success'))->toBe(1)
            ->and(substr_count($output, 'RESULT:validation'))->toBe(1);
        $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
        $this->assertDatabaseCount('expenses', 0);
        expect($vendor->fresh()->booking_status->value)->toBe('cancelled');
    } finally {
        $first?->stop();
        $second?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        VendorObligationResolution::query()->where('wedding_id_snapshot', $wedding->id)->delete();
        BudgetCategory::query()->where('id', $budget->budget_category_id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});

test('concurrent exact Vendor termination replay deletes once and records one resolution', function () {
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budget = Budget::factory()->for($wedding)->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create([
        'budget_category_id' => $budget->budget_category_id,
        'budget_id' => $budget->id,
        'agreed_price' => '100',
        'financial_sync_state' => 'enabled',
    ]);
    $expense = Expense::factory()->for($budget)->create([
        'source' => 'vendor_agreement',
        'canonical_vendor_id' => $vendor->id,
        'wedding_vendor_id' => $vendor->id,
        'amount' => '100',
        'paid_amount' => '0',
        'payment_history_protected' => false,
    ]);
    $fingerprint = app(BuildVendorObligationFingerprint::class)->handle($wedding, $user->id, $vendor, $expense);
    $first = null;
    $second = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $first = waitingVendorWriter(['terminate-delete', $user->id, $wedding->id, $vendor->id, $fingerprint, 'concurrent-vendor-delete']);
        $second = waitingVendorWriter(['terminate-delete', $user->id, $wedding->id, $vendor->id, $fingerprint, 'concurrent-vendor-delete']);
        DB::commit();
        $first->wait();
        $second->wait();

        expect($first->getExitCode())->toBe(0)
            ->and($second->getExitCode())->toBe(0)
            ->and($first->getOutput())->toContain('RESULT:success')
            ->and($second->getOutput())->toContain('RESULT:success');
        $this->assertDatabaseCount('vendor_obligation_resolutions', 1);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('wedding_vendors', 0);
    } finally {
        $first?->stop();
        $second?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->where('budget_id', $budget->id)->delete();
        WeddingVendor::query()->where('wedding_id', $wedding->id)->delete();
        $budget->delete();
        VendorObligationResolution::query()->where('wedding_id_snapshot', $wedding->id)->delete();
        BudgetCategory::query()->where('id', $budget->budget_category_id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
});
