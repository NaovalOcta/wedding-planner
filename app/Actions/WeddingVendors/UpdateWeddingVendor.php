<?php

namespace App\Actions\WeddingVendors;

use App\Actions\BudgetCategories\CreateBudgetCategory;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(private CreateBudgetCategory $createBudgetCategory) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, WeddingVendor $vendor, array $data): WeddingVendor
    {
        $persisted = WeddingVendor::query()->findOrFail($vendor->id);

        return DB::transaction(function () use ($user, $persisted, $data): WeddingVendor {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);
            $vendor = $wedding->weddingVendors()->lockForUpdate()->findOrFail($persisted->id);
            $data = Validator::make($this->normalizeVendorInput($data), $this->vendorRules($wedding, true))->validate();
            $category = isset($data['custom_category_name'])
                ? $this->createBudgetCategory->handle($user, $wedding, (string) $data['custom_category_name'])
                : BudgetCategory::availableFor($wedding)->lockForUpdate()->find($data['budget_category_id'] ?? $vendor->budget_category_id);
            if ($category === null) {
                throw ValidationException::withMessages(['budget_category_id' => __('The selected category is unavailable for this Wedding.')]);
            }
            $vendor->fill(Arr::only($data, $vendor->getFillable()));
            $vendor->budgetCategory()->associate($category);
            if (! $vendor->save()) {
                throw new RuntimeException('Vendor could not be saved.');
            }

            return $vendor->refresh();
        });
    }
}
