<?php

use App\Actions\Budgets\DeleteBudgets;
use App\Actions\Expenses\UpdateExpense;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('competing financial mutations reload locked targets payment and authorization', function (string $scenario) {
    $connection = DB::connection()->getConfig();
    DB::rollBack();
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($user)->for($wedding)->create();
    $budgets = Budget::factory()->count(2)->for($wedding)->create(['estimated_amount' => '100']);
    $categories = $budgets->pluck('budget_category_id')->all();
    $expense = Expense::factory()->for($budgets[0])->create(['amount' => '100', 'paid_amount' => '0']);
    $process = null;
    try {
        DB::beginTransaction();
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        $mode = match ($scenario) {
            'create-after-delete' => 'create',
            'update-after-delete', 'latest-payment' => 'update',
            'preserve-latest-payment' => 'notes',
            default => 'bulk',
        };
        $targets = $mode === 'bulk' ? [(string) $budgets[0]->id, (string) $budgets[1]->id]
            : [(string) ($mode === 'create' ? $budgets[0]->id : $expense->id)];
        $process = new Process([PHP_BINARY, base_path('tests/Fixtures/BudgetWrite.php'), $mode, (string) $user->id, (string) $wedding->id, ...$targets], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $connection['database'], 'DB_URL' => '',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'], 'DB_SOCKET' => $connection['unix_socket'] ?? '',
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
        ]);
        $output = '';
        $process->setTimeout(30)->start(function (string $type, string $chunk) use (&$output): void {
            $output .= $chunk;
        });
        $deadline = hrtime(true) + 15_000_000_000;
        while (! str_contains($output, 'ATTEMPT')) {
            $running = $process->isRunning();
            if ((! $running && ! str_contains($output, 'ATTEMPT')) || hrtime(true) > $deadline) {
                throw new RuntimeException('Financial worker did not reach Wedding lock: '.$output);
            }
            usleep(1000);
        }
        if (in_array($scenario, ['latest-payment', 'preserve-latest-payment'], true)) {
            app(UpdateExpense::class)->handle($user, $expense, ['paid_amount' => '75']);
        } elseif ($scenario === 'revoked') {
            WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        } elseif ($scenario === 'cancelled') {
            Wedding::query()->whereKey($wedding->id)->update(['status' => 'Cancelled']);
        } else {
            // Budget deletion is guarded by any Expense reference; remove the
            // fixture Expense first so the race exercises Budget deletion.
            Expense::query()->whereKey($expense->id)->delete();
            app(DeleteBudgets::class)->handle($user, $wedding, [(string) $budgets[0]->id]);
        }
        DB::commit();
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        $expected = match ($scenario) {
            'create-after-delete', 'update-after-delete' => 'missing',
            'overlap', 'latest-payment' => 'validation',
            'revoked', 'cancelled' => 'forbidden',
            default => 'success',
        };
        expect($process->getOutput())->toContain('RESULT:'.$expected);
        if (in_array($scenario, ['latest-payment', 'preserve-latest-payment'], true)) {
            expect($expense->fresh()->paid_amount)->toBe('75');
            expect($expense->fresh()->amount)->toBe('100');
            if ($scenario === 'preserve-latest-payment') {
                expect($expense->fresh()->notes)->toBe('Concurrent note');
            }
        }
        $this->assertModelExists($budgets[1]);
    } finally {
        $process?->stop();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Expense::query()->whereIn('budget_id', $budgets->modelKeys())->delete();
        Budget::query()->where('wedding_id', $wedding->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        DB::table('budget_categories')->whereIn('id', $categories)->delete();
        $wedding->forceDelete();
        $user->delete();
        DB::beginTransaction();
    }
})->with(['create-after-delete', 'update-after-delete', 'overlap', 'latest-payment', 'preserve-latest-payment', 'revoked', 'cancelled']);
