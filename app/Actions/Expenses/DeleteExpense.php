<?php

namespace App\Actions\Expenses;

use App\Actions\WeddingVendors\ResolveVendorObligation;
use App\Enums\ExpenseSource;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteExpense
{
    public function __construct(private ResolveVendorObligation $resolutions) {}

    /**
     * Return the stored outcome of an identical termination whose source
     * Expense no longer exists. Anything else stays an ordinary 404.
     *
     * @param  array<string, mixed>  $confirmation
     */
    public function replay(User $user, Wedding $wedding, int $budgetId, string $expenseId, array $confirmation): void
    {
        if (filter_var($confirmation['terminate_obligation'] ?? false, FILTER_VALIDATE_BOOL) !== true
            || ! $wedding->budgets()->whereKey($budgetId)->exists()) {
            $this->missing($expenseId);
        }

        $resolution = $this->resolutions->replay(
            $wedding,
            $user,
            ResolveVendorObligation::OPERATION_HISTORICAL_DELETE,
            (string) ($confirmation['idempotency_key'] ?? ''),
            (string) ($confirmation['obligation_fingerprint'] ?? ''),
        );

        if ($resolution === null
            || (int) $resolution->expense_id_snapshot !== (int) $expenseId
            || (int) $resolution->budget_id_snapshot !== $budgetId) {
            $this->missing($expenseId);
        }
    }

    /** @param array<string, mixed> $confirmation */
    public function handle(User $user, Expense $expense, array $confirmation = []): void
    {
        $persisted = Expense::query()->findOrFail($expense->id);
        $persistedBudget = Budget::query()->findOrFail($persisted->budget_id);

        DB::transaction(function () use ($user, $persisted, $persistedBudget, $confirmation): void {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            $expenseSnapshot = Expense::query()->findOrFail($persisted->id);
            $budgetSnapshot = Budget::query()->findOrFail($expenseSnapshot->budget_id);
            Gate::forUser($user)->authorize('delete', $expenseSnapshot);
            if ($budgetSnapshot->wedding_id !== $wedding->id) {
                $this->invalidExpenseState();
            }

            $source = $expenseSnapshot->getRawOriginal('source');
            $termination = filter_var($confirmation['terminate_obligation'] ?? false, FILTER_VALIDATE_BOOL)
                ? [
                    'fingerprint' => (string) ($confirmation['obligation_fingerprint'] ?? ''),
                    'idempotency_key' => (string) ($confirmation['idempotency_key'] ?? ''),
                ]
                : null;

            if ($source === ExpenseSource::HistoricalVendorAgreement->value) {
                $this->deleteHistorical($user, $wedding, $expenseSnapshot, $termination);

                return;
            }

            if ($source !== ExpenseSource::Manual->value) {
                throw ValidationException::withMessages([
                    'expense' => __('An automatic Vendor Expense cannot be deleted directly.'),
                ]);
            }

            if ($termination !== null) {
                throw ValidationException::withMessages([
                    'terminate_obligation' => __('This Expense does not represent a retained Vendor obligation.'),
                ]);
            }

            $vendor = null;
            if ($expenseSnapshot->wedding_vendor_id !== null) {
                $vendor = WeddingVendor::query()
                    ->where('wedding_id', $wedding->id)
                    ->whereKey($expenseSnapshot->wedding_vendor_id)
                    ->lockForUpdate()
                    ->first();
                if ($vendor === null) {
                    $this->invalidExpenseState();
                }
            }

            $currentBudget = $wedding->budgets()->lockForUpdate()->findOrFail($budgetSnapshot->id);
            $currentExpense = $currentBudget->expenses()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('delete', $currentExpense);

            if ($currentExpense->getRawOriginal('source') !== ExpenseSource::Manual->value
                || $currentExpense->canonical_vendor_id !== null
                || $currentExpense->wedding_vendor_id !== $vendor?->id
                || $currentExpense->paid_amount === null
                || ! BigDecimal::of((string) $currentExpense->paid_amount)->isZero()
                || $currentExpense->payment_history_protected !== false) {
                throw ValidationException::withMessages([
                    'expense' => __('Only a known unpaid, unprotected Manual Expense can be deleted.'),
                ]);
            }

            $currentExpense->delete();
        });
    }

    /**
     * @param  array{fingerprint: string, idempotency_key: string}|null  $termination
     */
    private function deleteHistorical(User $user, Wedding $wedding, Expense $expense, ?array $termination): void
    {
        if ($termination === null) {
            throw ValidationException::withMessages([
                'terminate_obligation' => __('Deleting a historical obligation requires a fresh full-termination confirmation.'),
            ]);
        }

        $budget = $wedding->budgets()->lockForUpdate()->findOrFail($expense->budget_id);
        $current = $budget->expenses()->lockForUpdate()->findOrFail($expense->id);
        Gate::forUser($user)->authorize('delete', $current);
        $this->resolutions->verify(
            $wedding,
            $user,
            $current,
            ResolveVendorObligation::OPERATION_HISTORICAL_DELETE,
            $termination['fingerprint'],
        );
        $this->resolutions->persist(
            $wedding,
            $user,
            $current,
            ResolveVendorObligation::OPERATION_HISTORICAL_DELETE,
            $termination['fingerprint'],
            $termination['idempotency_key'],
        );
    }

    private function invalidExpenseState(): never
    {
        throw ValidationException::withMessages([
            'expense' => __('Expense ownership or financial mode could not be verified. No changes were saved.'),
        ]);
    }

    private function missing(string $expenseId): never
    {
        throw (new ModelNotFoundException)->setModel(Expense::class, [$expenseId]);
    }
}
