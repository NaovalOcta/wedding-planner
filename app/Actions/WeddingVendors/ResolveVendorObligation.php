<?php

namespace App\Actions\WeddingVendors;

use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Expense;
use App\Models\User;
use App\Models\VendorObligationResolution;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

/**
 * Durable attestation that an unpaid Vendor obligation has ended.
 *
 * Evidence is written in the same transaction as the eligible obligation
 * removal. Snapshot columns deliberately have no cascading foreign keys, so
 * deleting the Vendor or Expense later cannot erase the record.
 */
class ResolveVendorObligation
{
    public const OPERATION_VENDOR_CANCEL = 'vendor_cancel';

    public const OPERATION_VENDOR_DELETE = 'vendor_delete';

    public const OPERATION_HISTORICAL_DELETE = 'historical_expense_delete';

    public const OUTCOME_TERMINATED = 'terminated';

    public function __construct(private BuildVendorObligationFingerprint $fingerprint) {}

    /**
     * Validate eligibility and the actor's fresh confirmation before mutation.
     */
    public function verify(
        Wedding $wedding,
        User $actor,
        Expense $expense,
        string $operation,
        string $expectedFingerprint,
        ?WeddingVendor $vendor = null,
    ): void {
        $this->assertTransaction();
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            $this->rejectFingerprint();
        }
        $this->assertEligible($wedding, $expense, $operation, $vendor);

        $current = $this->fingerprint->handle($wedding, (int) $actor->id, $vendor, $expense);
        if (! hash_equals($current, $expectedFingerprint)) {
            throw ValidationException::withMessages([
                'obligation_fingerprint' => __('The financial state changed after confirmation. Reload and confirm again.'),
            ]);
        }
    }

    /**
     * Return a previously stored outcome for an identical replay, reject a
     * reused key with a different operation or state, or null when unseen.
     */
    public function replay(
        Wedding $wedding,
        User $actor,
        string $operation,
        string $idempotencyKey,
        string $expectedFingerprint,
    ): ?VendorObligationResolution {
        $this->assertTransaction();

        $existing = VendorObligationResolution::query()
            ->where('wedding_id_snapshot', $wedding->id)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();
        if ($existing === null) {
            return null;
        }

        if ((int) $existing->wedding_id_snapshot !== (int) $wedding->id
            || $existing->operation !== $operation
            || (string) $existing->cycle_token !== (string) $wedding->getRawOriginal('planning_cycle_version')
            || ! hash_equals((string) $existing->state_fingerprint, $expectedFingerprint)
            || (int) $existing->actor_id_snapshot !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('This confirmation was already used for different financial state. Reload and confirm again.'),
            ]);
        }

        return $existing;
    }

    /**
     * Persist attributable evidence and remove the eligible obligation atomically.
     */
    public function persist(
        Wedding $wedding,
        User $actor,
        Expense $expense,
        string $operation,
        string $stateFingerprint,
        string $idempotencyKey,
        ?WeddingVendor $vendor = null,
    ): VendorObligationResolution {
        $this->assertTransaction();
        if (preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $idempotencyKey) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $stateFingerprint) !== 1) {
            $this->rejectFingerprint();
        }

        $replay = $this->replay($wedding, $actor, $operation, $idempotencyKey, $stateFingerprint);
        if ($replay !== null) {
            if (Expense::query()->whereKey($expense->id)->exists()) {
                throw ValidationException::withMessages([
                    'idempotency_key' => __('The stored resolution does not match the current obligation. Reload and confirm again.'),
                ]);
            }

            return $replay;
        }

        $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->first();
        if ($expense === null) {
            $this->reject();
        }
        $this->assertEligible($wedding, $expense, $operation, $vendor);

        try {
            $resolution = VendorObligationResolution::query()->create([
                'wedding_id_snapshot' => (int) $wedding->id,
                'cycle_token' => (string) $wedding->getRawOriginal('planning_cycle_version'),
                'vendor_id_snapshot' => $vendor?->id,
                'expense_id_snapshot' => (int) $expense->id,
                'budget_id_snapshot' => (int) $expense->budget_id,
                'actor_id_snapshot' => (int) $actor->id,
                'actor_reference' => hash('sha256', 'vendor-obligation-actor|'.$actor->id),
                'confirmed_at' => CarbonImmutable::now('UTC'),
                'operation' => $operation,
                'outcome' => self::OUTCOME_TERMINATED,
                'amount' => (string) $expense->amount,
                'paid_amount' => $expense->paid_amount === null ? null : (string) $expense->paid_amount,
                'payment_history_protected' => (bool) $expense->payment_history_protected,
                'state_fingerprint' => $stateFingerprint,
                'idempotency_key' => $idempotencyKey,
            ]);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages([
                    'idempotency_key' => __('This confirmation was already used. Reload and confirm again.'),
                ]);
            }

            throw $exception;
        }

        if (! Expense::query()->whereKey($expense->id)->delete()) {
            throw new RuntimeException('The eligible Vendor obligation could not be removed.');
        }

        return $resolution;
    }

    private function assertEligible(
        Wedding $wedding,
        Expense $expense,
        string $operation,
        ?WeddingVendor $vendor,
    ): void {
        if (! in_array($operation, [
            self::OPERATION_VENDOR_CANCEL,
            self::OPERATION_VENDOR_DELETE,
            self::OPERATION_HISTORICAL_DELETE,
        ], true)) {
            $this->reject();
        }

        $tenantValid = Expense::query()
            ->whereKey($expense->id)
            ->whereHas('budget', fn (Builder $query): Builder => $query->where('wedding_id', $wedding->id))
            ->exists();
        $source = $expense->getRawOriginal('source');
        $amount = BigDecimal::of((string) $expense->amount);
        $paid = $expense->paid_amount === null ? null : BigDecimal::of((string) $expense->paid_amount);

        if (! $tenantValid
            || $paid === null
            || ! $paid->isZero()
            || $expense->payment_history_protected !== false
            || $amount->isLessThan('0')
            || ! in_array($source, [
                ExpenseSource::VendorAgreement->value,
                ExpenseSource::HistoricalVendorAgreement->value,
            ], true)) {
            $this->reject();
        }

        if ($operation === self::OPERATION_HISTORICAL_DELETE) {
            if ($source !== ExpenseSource::HistoricalVendorAgreement->value
                || $vendor !== null
                || $expense->canonical_vendor_id !== null
                || $expense->wedding_vendor_id !== null) {
                $this->reject();
            }

            return;
        }

        if ($vendor === null
            || $source !== ExpenseSource::VendorAgreement->value
            || $vendor->wedding_id !== $wedding->id
            || $expense->canonical_vendor_id !== $vendor->id
            || $expense->wedding_vendor_id !== $vendor->id
            || $vendor->budget_id !== $expense->budget_id
            || $vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled
            || $vendor->agreed_price === null
            || ! BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0')
            || ! BigDecimal::of((string) $vendor->agreed_price)->isEqualTo($amount)) {
            $this->reject();
        }
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Vendor obligation resolution requires a Wedding transaction.');
        }
    }

    private function reject(): never
    {
        throw ValidationException::withMessages([
            'terminate_obligation' => __('Only a known unpaid, unprotected obligation can be resolved. No changes were saved.'),
        ]);
    }

    private function rejectFingerprint(): never
    {
        throw ValidationException::withMessages([
            'obligation_fingerprint' => __('A fresh confirmation fingerprint is required. Reload and confirm again.'),
        ]);
    }
}
