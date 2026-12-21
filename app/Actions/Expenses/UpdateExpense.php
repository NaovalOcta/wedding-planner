<?php

namespace App\Actions\Expenses;

use App\Concerns\ExpenseValidationRules;
use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateExpense
{
    use ExpenseValidationRules;

    /** @param array<string, mixed> $data */
    public function handle(User $user, Expense $expense, array $data): Expense
    {
        $persisted = Expense::query()->findOrFail($expense->id);
        $persistedBudget = Budget::query()->findOrFail($persisted->budget_id);

        return DB::transaction(function () use ($user, $persisted, $persistedBudget, $data): Expense {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persistedBudget->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);

            $expenseSnapshot = Expense::query()->findOrFail($persisted->id);
            $budgetSnapshot = Budget::query()->findOrFail($expenseSnapshot->budget_id);
            if ($budgetSnapshot->wedding_id !== $wedding->id) {
                $this->invalidExpenseState();
            }

            $candidateVendorIds = collect([
                $expenseSnapshot->wedding_vendor_id,
                $expenseSnapshot->canonical_vendor_id,
                $data['wedding_vendor_id'] ?? null,
            ])->filter(fn (mixed $id): bool => $id !== null)->unique()->sort()->values();
            $vendors = WeddingVendor::query()->where('wedding_id', $wedding->id)
                ->whereKey($candidateVendorIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($vendors->count() !== $candidateVendorIds->count()) {
                throw ValidationException::withMessages([
                    'wedding_vendor_id' => __('The selected Vendor is unavailable for this Wedding.'),
                ]);
            }

            $budget = $wedding->budgets()->lockForUpdate()->findOrFail($expenseSnapshot->budget_id);
            $expense = $budget->expenses()->lockForUpdate()->findOrFail($persisted->id);
            Gate::forUser($user)->authorize('update', $expense);
            $data = Validator::make($this->normalizeExpenseInput($data), $this->expenseRules($wedding, true, $expense, $data))->validate();
            $source = $expense->getRawOriginal('source');
            $this->validateModeAuthority($source, $data);
            $this->validatePersistedMode($wedding, $budget, $expense, $source, $vendors);
            $this->validatePaymentPair($data, $expense);

            if ($source === ExpenseSource::Manual->value && array_key_exists('wedding_vendor_id', $data)) {
                $vendor = $data['wedding_vendor_id'] !== null ? $vendors->get((int) $data['wedding_vendor_id']) : null;
                if ($vendor !== null && $expense->wedding_vendor_id !== $vendor->id) {
                    $expense->vendor_name = $vendor->vendor_name;
                }
                $expense->weddingVendor()->associate($vendor);
            }
            $expense->fill(Arr::only($data, ['name', 'vendor_name', 'amount', 'paid_amount', 'expense_date', 'description', 'notes']));
            $this->preservePaymentProtection($expense, $data);
            if (! $expense->save()) {
                throw new RuntimeException('Expense could not be saved.');
            }

            return $expense;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateModeAuthority(string $source, array $data): void
    {
        $fields = array_diff(array_keys($data), ['expected_cycle']);
        $allowed = match ($source) {
            ExpenseSource::Manual->value => ['name', 'vendor_name', 'wedding_vendor_id', 'amount', 'paid_amount', 'expense_date', 'description', 'notes'],
            ExpenseSource::VendorAgreement->value => ['paid_amount', 'description', 'notes'],
            ExpenseSource::HistoricalVendorAgreement->value => ['paid_amount', 'description', 'notes'],
            default => [],
        };

        if (array_diff($fields, $allowed) !== []) {
            throw ValidationException::withMessages([
                'expense' => __('This Expense mode does not allow the requested fields to be changed.'),
            ]);
        }
    }

    /**
     * @param  Collection<int|string, WeddingVendor>  $vendors
     */
    private function validatePersistedMode(
        Wedding $wedding,
        Budget $budget,
        Expense $expense,
        string $source,
        Collection $vendors,
    ): void {
        if ($budget->wedding_id !== $wedding->id || $expense->budget_id !== $budget->id) {
            $this->invalidExpenseState();
        }

        if ($source === ExpenseSource::Manual->value) {
            if ($expense->canonical_vendor_id !== null
                || ($expense->wedding_vendor_id !== null && ! $vendors->has($expense->wedding_vendor_id))) {
                $this->invalidExpenseState();
            }

            return;
        }

        if ($source === ExpenseSource::VendorAgreement->value) {
            $vendor = $expense->canonical_vendor_id === null ? null : $vendors->get($expense->canonical_vendor_id);
            if ($vendor === null
                || $expense->wedding_vendor_id !== $vendor->id
                || $vendor->wedding_id !== $wedding->id
                || $vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled
                || $vendor->budget_id !== $budget->id
                || $vendor->agreed_price === null
                || ! BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0')
                || ! BigDecimal::of((string) $expense->amount)->isEqualTo((string) $vendor->agreed_price)
                || $expense->payment_history_protected === null) {
                $this->invalidExpenseState();
            }

            return;
        }

        if ($source === ExpenseSource::HistoricalVendorAgreement->value
            && ($expense->canonical_vendor_id !== null || $expense->wedding_vendor_id !== null)) {
            $this->invalidExpenseState();
        }

        if (! in_array($source, [
            ExpenseSource::Manual->value,
            ExpenseSource::VendorAgreement->value,
            ExpenseSource::HistoricalVendorAgreement->value,
        ], true)) {
            $this->invalidExpenseState();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function preservePaymentProtection(Expense $expense, array $data): void
    {
        $paid = array_key_exists('paid_amount', $data) ? $data['paid_amount'] : $expense->paid_amount;
        if ($expense->payment_history_protected !== false
            || $paid === null
            || ! BigDecimal::of((string) $paid)->isZero()) {
            $expense->payment_history_protected = true;
        }
    }

    private function invalidExpenseState(): never
    {
        throw ValidationException::withMessages([
            'expense' => __('Expense ownership or financial mode could not be verified. No changes were saved.'),
        ]);
    }
}
