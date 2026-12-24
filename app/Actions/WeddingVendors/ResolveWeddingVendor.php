<?php

namespace App\Actions\WeddingVendors;

use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

class ResolveWeddingVendor
{
    public function handle(User $user, Wedding $wedding, int $vendorId): WeddingVendor
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Vendor association requires an enclosing transaction.');
        }
        $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        Gate::forUser($user)->authorize('update', $wedding);
        $vendor = $wedding->weddingVendors()->lockForUpdate()->find($vendorId);
        if ($vendor === null || ! BudgetCategory::availableFor($wedding)->whereKey($vendor->budget_category_id)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['wedding_vendor_id' => __('The selected vendor is unavailable for this Wedding.')]);
        }

        return $vendor;
    }
}
