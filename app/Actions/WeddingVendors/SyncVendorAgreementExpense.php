<?php

namespace App\Actions\WeddingVendors;

use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

class SyncVendorAgreementExpense
{
    /**
     * @param  array{budget_id: int|string|null, agreed_price: ?string, booking_status: WeddingVendorBookingStatus}|null  $previousAgreement
     */
    public function handle(Wedding $wedding, WeddingVendor $vendor, ?array $previousAgreement = null): ?Expense
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Vendor agreement synchronization requires a Wedding transaction.');
        }

        if ($vendor->wedding_id !== $wedding->id) {
            throw ValidationException::withMessages(['budget_id' => __('The selected Budget is unavailable for this Wedding.')]);
        }

        $invalidLinkedRowsExist = Expense::query()
            ->where('wedding_vendor_id', $vendor->id)
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('source')
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where('source', '!=', ExpenseSource::Manual->value)
                    ->where(fn (Builder $query): Builder => $query
                        ->whereNull('canonical_vendor_id')
                        ->orWhere('canonical_vendor_id', '!=', $vendor->id)))
                ->orWhere(fn (Builder $query): Builder => $query
                    ->where('source', ExpenseSource::Manual->value)
                    ->whereNotNull('canonical_vendor_id')))
            ->exists();
        if ($invalidLinkedRowsExist) {
            $this->invalidState();
        }

        $canonicalRows = Expense::query()
            ->where('canonical_vendor_id', $vendor->id)
            ->orderBy('id')
            ->get(['id', 'budget_id']);
        if ($canonicalRows->count() > 1) {
            $this->invalidState();
        }

        $targetBudgetId = $vendor->budget_id;
        $budgetIds = $canonicalRows->pluck('budget_id')
            ->push($targetBudgetId, $previousAgreement['budget_id'] ?? null)
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $budgets = Budget::query()->whereIn('id', $budgetIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($budgets->count() !== $budgetIds->count()
            || $budgets->contains(fn (Budget $budget): bool => $budget->wedding_id !== $wedding->id)) {
            throw ValidationException::withMessages(['budget_id' => __('The selected Budget is unavailable for this Wedding.')]);
        }

        $expense = Expense::query()
            ->where('canonical_vendor_id', $vendor->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($expense !== null && (
            $expense->getRawOriginal('source') !== ExpenseSource::VendorAgreement->value
            || $expense->wedding_vendor_id !== $vendor->id
            || $expense->budget_id === null
        )) {
            $this->invalidState();
        }

        if ($expense !== null) {
            $previousPrice = $previousAgreement['agreed_price'] ?? null;
            if ($previousAgreement === null
                || $previousPrice === null
                || ! BigDecimal::of($previousPrice)->isGreaterThan('0')
                || (string) $expense->budget_id !== (string) $previousAgreement['budget_id']
                || ! BigDecimal::of((string) $expense->amount)->isEqualTo($previousPrice)
                || $expense->payment_history_protected === null) {
                $this->invalidState();
            }
        } elseif ($previousAgreement !== null
            && $vendor->financial_sync_state === WeddingVendorFinancialSyncState::Enabled
            && $previousAgreement['booking_status'] !== WeddingVendorBookingStatus::Cancelled
            && $previousAgreement['agreed_price'] !== null
            && BigDecimal::of($previousAgreement['agreed_price'])->isGreaterThan('0')) {
            $this->invalidState();
        }

        $price = $vendor->agreed_price;
        if ($price !== null && BigDecimal::of((string) $price)->isLessThan('0')) {
            $this->invalidState();
        }

        if ($vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled
            || $vendor->booking_status === WeddingVendorBookingStatus::Cancelled) {
            return $expense;
        }

        if ($price === null || BigDecimal::of((string) $price)->isZero()) {
            if ($expense !== null) {
                throw ValidationException::withMessages([
                    'agreed_price' => __('An existing Vendor obligation cannot be cleared through an ordinary edit.'),
                ]);
            }

            return null;
        }

        if ($targetBudgetId === null || ! $budgets->has($targetBudgetId)) {
            throw ValidationException::withMessages([
                'budget_id' => __('Select a Budget in this Wedding for a Vendor with an agreed price.'),
            ]);
        }

        if ($expense === null) {
            $expense = new Expense;
            $expense->budget_id = $targetBudgetId;
            $expense->name = $this->agreementName($vendor->vendor_name);
            $expense->vendor_name = $vendor->vendor_name;
            $expense->amount = (string) $price;
            $expense->paid_amount = '0';
            $expense->expense_date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
            $expense->description = null;
            $expense->source = ExpenseSource::VendorAgreement;
            $expense->canonical_vendor_id = $vendor->id;
            $expense->wedding_vendor_id = $vendor->id;
            $expense->payment_history_protected = false;

            if (! $expense->save()) {
                throw new RuntimeException('Vendor agreement Expense could not be created.');
            }

            return $expense;
        }

        if ($expense->payment_history_protected === null) {
            $this->invalidState();
        }

        $currentAmount = BigDecimal::of((string) $expense->amount);
        $nextAmount = BigDecimal::of((string) $price);
        $paidAmount = $expense->paid_amount === null ? null : BigDecimal::of((string) $expense->paid_amount);

        if ($nextAmount->isLessThan($currentAmount) && $paidAmount === null) {
            throw ValidationException::withMessages([
                'agreed_price' => __('The recorded payment is unknown; the agreed price cannot be decreased.'),
            ]);
        }

        if ($paidAmount !== null && $nextAmount->isLessThan($paidAmount)) {
            throw ValidationException::withMessages([
                'agreed_price' => __('The agreed price cannot be lower than the recorded payment.'),
            ]);
        }

        $expense->budget_id = $targetBudgetId;
        $expense->amount = (string) $price;
        if ($expense->paid_amount === null || ! BigDecimal::of((string) $expense->paid_amount)->isZero()) {
            $expense->payment_history_protected = true;
        }
        if (! $expense->save()) {
            throw new RuntimeException('Vendor agreement Expense could not be updated.');
        }

        return $expense;
    }

    private function agreementName(string $vendorName): string
    {
        return mb_substr('Kesepakatan harga — '.$vendorName, 0, 255, 'UTF-8');
    }

    private function invalidState(): never
    {
        throw ValidationException::withMessages([
            'agreed_price' => __('Vendor financial ownership could not be verified. No changes were saved.'),
        ]);
    }
}
