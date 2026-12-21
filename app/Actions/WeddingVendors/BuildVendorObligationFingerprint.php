<?php

namespace App\Actions\WeddingVendors;

use App\Models\Expense;
use App\Models\Wedding;
use App\Models\WeddingVendor;

class BuildVendorObligationFingerprint
{
    /**
     * Bind a termination confirmation to the exact Wedding cycle, actor and
     * obligation state the actor observed before confirming.
     */
    public function handle(Wedding $wedding, int $actorId, ?WeddingVendor $vendor, Expense $expense): string
    {
        $state = [
            'version' => 1,
            'wedding_id' => (int) $wedding->id,
            'cycle' => (string) $wedding->getRawOriginal('planning_cycle_version'),
            'actor_id' => $actorId,
            'vendor' => $vendor === null ? null : [
                'id' => (int) $vendor->id,
                'agreed_price' => $vendor->agreed_price,
                'budget_id' => $vendor->budget_id === null ? null : (int) $vendor->budget_id,
                'booking_status' => $vendor->booking_status->value,
                'financial_sync_state' => $vendor->financial_sync_state?->value,
            ],
            'expense' => [
                'id' => (int) $expense->id,
                'budget_id' => (int) $expense->budget_id,
                'source' => $expense->getRawOriginal('source'),
                'canonical_vendor_id' => $expense->canonical_vendor_id === null ? null : (int) $expense->canonical_vendor_id,
                'wedding_vendor_id' => $expense->wedding_vendor_id === null ? null : (int) $expense->wedding_vendor_id,
                'amount' => (string) $expense->amount,
                'paid_amount' => $expense->paid_amount === null ? null : (string) $expense->paid_amount,
                'payment_history_protected' => $expense->payment_history_protected,
                'expense_date' => $expense->expense_date->toDateString(),
                'name' => $expense->name,
                'vendor_name' => $expense->vendor_name,
            ],
        ];

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
