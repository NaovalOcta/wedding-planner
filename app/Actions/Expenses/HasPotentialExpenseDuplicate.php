<?php

namespace App\Actions\Expenses;

use App\Enums\ExpenseSource;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Expense;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Builder;
use Normalizer;

class HasPotentialExpenseDuplicate
{
    public function handle(Wedding $wedding, int $vendorId, string $name, ?int $excludeExpenseId = null): bool
    {
        $normalizedName = $this->normalizeName($name);
        if ($normalizedName === '') {
            return false;
        }

        $expenses = Expense::query()
            ->whereHas('budget', fn (Builder $query): Builder => $query->where('wedding_id', $wedding->id))
            ->whereNotNull('name')
            ->where(function (Builder $query) use ($wedding, $vendorId): void {
                $query->where(function (Builder $manual) use ($vendorId): void {
                    $manual->where('source', ExpenseSource::Manual->value)
                        ->where('wedding_vendor_id', $vendorId)
                        ->whereNull('canonical_vendor_id');
                })->orWhere(function (Builder $automatic) use ($wedding, $vendorId): void {
                    $automatic->where('source', ExpenseSource::VendorAgreement->value)
                        ->where('wedding_vendor_id', $vendorId)
                        ->where('canonical_vendor_id', $vendorId)
                        ->whereHas('canonicalVendor', fn (Builder $vendor): Builder => $vendor
                            ->where('wedding_id', $wedding->id)
                            ->where('booking_status', '!=', WeddingVendorBookingStatus::Cancelled->value)
                            ->where('financial_sync_state', WeddingVendorFinancialSyncState::Enabled->value));
                });
            })
            ->when($excludeExpenseId !== null, fn (Builder $query): Builder => $query->whereKeyNot($excludeExpenseId))
            ->orderBy('id')
            ->get(['id', 'name']);

        return $expenses->contains(fn (Expense $expense): bool => $this->normalizeName((string) $expense->name) === $normalizedName);
    }

    private function normalizeName(string $name): string
    {
        $trimmedName = trim($name);
        $unicodeNormalizedName = Normalizer::normalize($trimmedName, Normalizer::FORM_C);

        return mb_strtolower(is_string($unicodeNormalizedName) ? $unicodeNormalizedName : $trimmedName, 'UTF-8');
    }
}
