<?php

namespace App\Actions\WeddingVendors;

use App\Actions\Appointments\DeleteEmptyRecurrenceGroups;
use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
use App\Models\RecurrenceGroup;
use App\Models\User;
use App\Models\VendorObligationResolution;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

class DeleteLockedWeddingVendors
{
    public function __construct(
        private DeleteEmptyRecurrenceGroups $groups,
        private BuildWeddingVendorDeletionFingerprints $fingerprints,
        private ResolveVendorObligation $resolutions,
    ) {}

    /**
     * @param  Collection<int, WeddingVendor>  $vendors
     * @param  array<string, string>|null  $expectedFingerprints
     * @param  array{fingerprint: string, idempotency_key: string}|null  $termination
     */
    public function handle(Wedding $wedding, Collection $vendors, ?array $expectedFingerprints = null, ?User $actor = null, ?array $termination = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Vendor deletion requires an enclosing Wedding transaction.');
        }
        if ($vendors->isEmpty() || $vendors->contains(fn (WeddingVendor $vendor): bool => $vendor->wedding_id !== $wedding->id)) {
            $this->invalid();
        }
        $ids = $vendors->modelKeys();
        $categoryIds = $vendors->pluck('budget_category_id')->unique()->all();
        $expenseQuery = Expense::query()->where(fn (Builder $query): Builder => $query
            ->whereIn('wedding_vendor_id', $ids)->orWhereIn('canonical_vendor_id', $ids));
        $appointmentQuery = Appointment::query()->whereIn('wedding_vendor_id', $ids);
        $groupIds = (clone $appointmentQuery)->whereNotNull('recurrence_group_id')->pluck('recurrence_group_id')->unique()->all();
        $budgetIds = $vendors->pluck('budget_id')->filter()->merge((clone $expenseQuery)->pluck('budget_id'))->unique()->values();

        // Reject foreign aggregates before acquiring dependency locks. The Wedding lock serializes valid association writers.
        if (BudgetCategory::availableFor($wedding)->whereKey($categoryIds)->count() !== count($categoryIds)) {
            throw ValidationException::withMessages(['vendor' => __('Vendor ownership integrity could not be verified.')]);
        }
        if ((clone $expenseQuery)->whereDoesntHave('budget', fn (Builder $query): Builder => $query->where('wedding_id', $wedding->id))->exists()
            || (clone $appointmentQuery)->where('wedding_id', '!=', $wedding->id)->exists()) {
            $this->invalid();
        }
        if (RecurrenceGroup::query()->whereKey($groupIds)->where('wedding_id', $wedding->id)->count() !== count($groupIds)
            || Appointment::query()->whereIn('recurrence_group_id', $groupIds)->where('wedding_id', '!=', $wedding->id)->exists()) {
            throw ValidationException::withMessages(['appointment' => __('Recurrence ownership integrity could not be verified.')]);
        }
        $categories = BudgetCategory::availableFor($wedding)->whereKey($categoryIds)->orderBy('id')->lockForUpdate()->get();
        $budgets = Budget::query()->whereKey($budgetIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $expenses = (clone $expenseQuery)->orderBy('id')->lockForUpdate()->get();
        $appointments = (clone $appointmentQuery)->orderBy('id')->lockForUpdate()->get();
        $lockedGroupIds = $appointments->pluck('recurrence_group_id')->filter(fn (mixed $id): bool => $id !== null)->unique()->all();
        if ($categories->count() !== count($categoryIds) || $budgets->count() !== $budgetIds->count()
            || $budgets->contains(fn (Budget $budget): bool => $budget->wedding_id !== $wedding->id)
            || $expenses->contains(fn (Expense $expense): bool => $budgets->get($expense->budget_id)?->wedding_id !== $wedding->id
                || $expense->vendor_name === null || preg_match('/[^\s\p{Z}]/u', $expense->vendor_name) !== 1)
            || $appointments->contains(fn (Appointment $appointment): bool => $appointment->wedding_id !== $wedding->id)) {
            $this->invalid();
        }
        foreach ($expenses as $expense) {
            $source = $expense->getRawOriginal('source');
            $vendorId = $expense->canonical_vendor_id ?? $expense->wedding_vendor_id;
            $amount = BigDecimal::of((string) $expense->amount);
            $paidAmount = $expense->paid_amount === null
                ? null
                : BigDecimal::of((string) $expense->paid_amount);
            if (! in_array($source, [ExpenseSource::Manual->value, ExpenseSource::VendorAgreement->value], true)
                || $vendorId === null || ! in_array((int) $vendorId, $ids, true)
                || $amount->isLessThan('0')
                || ($paidAmount !== null
                    && ($paidAmount->isLessThan('0') || $paidAmount->isGreaterThan($amount)))
                || ($source === ExpenseSource::Manual->value && $expense->canonical_vendor_id !== null)
                || ($source === ExpenseSource::VendorAgreement->value
                    && ($expense->canonical_vendor_id !== $expense->wedding_vendor_id || $expense->canonical_vendor_id === null))) {
                $this->invalid();
            }
        }
        $canonicalByVendor = $expenses->filter(fn (Expense $expense): bool => $expense->getRawOriginal('source') === ExpenseSource::VendorAgreement->value)
            ->groupBy('canonical_vendor_id');
        $resolvedVendorIds = VendorObligationResolution::query()
            ->where('wedding_id_snapshot', $wedding->id)
            ->where('cycle_token', (string) $wedding->getRawOriginal('planning_cycle_version'))
            ->where('operation', ResolveVendorObligation::OPERATION_VENDOR_CANCEL)
            ->orderBy('id')
            ->pluck('vendor_id_snapshot')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        foreach ($vendors as $vendor) {
            $canonicalRows = $canonicalByVendor->get($vendor->id, collect());
            $hasPositivePrice = $vendor->agreed_price !== null
                && BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0');
            $isResolved = in_array((int) $vendor->id, $resolvedVendorIds, true);
            $canonicalInvalid = $hasPositivePrice
                ? ($isResolved ? $canonicalRows->count() > 1 : $canonicalRows->count() !== 1)
                : $canonicalRows->isNotEmpty();

            if (($vendor->agreed_price !== null && BigDecimal::of((string) $vendor->agreed_price)->isLessThan('0'))
                || $canonicalInvalid) {
                $this->invalid();
            }
        }
        foreach ($expenses as $expense) {
            if ($expense->getRawOriginal('source') !== ExpenseSource::VendorAgreement->value) {
                continue;
            }

            $vendor = $vendors->firstWhere('id', $expense->canonical_vendor_id);
            if ($vendor === null
                || $vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled
                || $vendor->budget_id !== $expense->budget_id
                || $vendor->agreed_price === null
                || ! BigDecimal::of((string) $vendor->agreed_price)->isGreaterThan('0')
                || ! BigDecimal::of((string) $vendor->agreed_price)->isEqualTo((string) $expense->amount)) {
                $this->invalid();
            }

        }
        $groups = $this->groups->validate($wedding, $lockedGroupIds);
        if ($expectedFingerprints !== null) {
            $currentFingerprints = $this->fingerprints->fromRows(
                $wedding,
                $vendors,
                $budgets,
                $expenses,
                $appointments,
                $groups,
            );
            $expected = [];
            foreach ($expectedFingerprints as $id => $fingerprint) {
                $expected[(string) $id] = $fingerprint;
            }
            $expectedIds = array_keys($expected);
            $currentIds = array_keys($currentFingerprints);
            sort($expectedIds);
            sort($currentIds);
            $errorKey = $vendors->count() === 1 ? 'deletion_fingerprint' : 'deletion_fingerprints';
            if ($expectedIds !== $currentIds) {
                throw ValidationException::withMessages([$errorKey => __('Vendor financial or appointment data changed after confirmation. Reload and confirm again.')]);
            }
            foreach ($currentFingerprints as $id => $fingerprint) {
                if (! hash_equals($fingerprint, $expected[$id] ?? '')) {
                    throw ValidationException::withMessages([$errorKey => __('Vendor financial or appointment data changed after confirmation. Reload and confirm again.')]);
                }
            }
        }
        if ($appointments->contains(fn (Appointment $appointment): bool => ($appointment->recurrence_group_id === null) !== ($appointment->recurrence_sequence === null))) {
            throw ValidationException::withMessages(['vendor' => __('Appointment grouping integrity could not be verified.')]);
        }
        $terminatedExpenseIds = [];
        if ($termination !== null) {
            if ($vendors->count() !== 1 || $actor === null) {
                $this->invalid();
            }
            $canonical = $expenses->first(fn (Expense $expense): bool => $expense->getRawOriginal('source') === ExpenseSource::VendorAgreement->value
                && $expense->canonical_vendor_id === $vendors->first()->id);
            if ($canonical === null) {
                $this->invalid();
            }
            $this->resolutions->verify(
                $wedding,
                $actor,
                $canonical,
                ResolveVendorObligation::OPERATION_VENDOR_DELETE,
                $termination['fingerprint'],
                $vendors->first(),
            );
            $terminatedExpenseIds[(int) $canonical->id] = true;
        }
        foreach ($expenses as $expense) {
            if ($expense->getRawOriginal('source') === ExpenseSource::VendorAgreement->value) {
                if (isset($terminatedExpenseIds[(int) $expense->id])) {
                    if ($actor === null || $termination === null) {
                        $this->invalid();
                    }
                    $this->resolutions->persist(
                        $wedding,
                        $actor,
                        $expense,
                        ResolveVendorObligation::OPERATION_VENDOR_DELETE,
                        $termination['fingerprint'],
                        $termination['idempotency_key'],
                        $vendors->first(),
                    );

                    continue;
                }
                if ($expense->payment_history_protected !== false
                    || $expense->paid_amount === null
                    || BigDecimal::of((string) $expense->paid_amount)->isGreaterThan('0')) {
                    $expense->payment_history_protected = true;
                }
                $expense->source = ExpenseSource::HistoricalVendorAgreement;
                $expense->canonical_vendor_id = null;
            }
            $expense->wedding_vendor_id = null;
            if (! $expense->save()) {
                throw new RuntimeException('Expense references could not be preserved.');
            }
        }
        if ($appointments->isNotEmpty() && Appointment::query()->whereKey($appointments->modelKeys())->whereIn('wedding_vendor_id', $ids)->delete() !== $appointments->count()) {
            throw new RuntimeException('Appointments could not be deleted.');
        }
        $this->groups->handle($wedding, $lockedGroupIds);
        foreach ($vendors as $vendor) {
            if (! $vendor->delete()) {
                throw new RuntimeException('Vendor could not be deleted.');
            }
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['vendor' => __('Vendor dependency ownership integrity could not be verified.')]);
    }
}
