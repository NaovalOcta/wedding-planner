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

class CreateWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(private CreateBudgetCategory $createBudgetCategory) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, array $data): WeddingVendor
    {
        return DB::transaction(function () use ($user, $wedding, $data): WeddingVendor {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::forUser($user)->authorize('create', [WeddingVendor::class, $wedding]);
            $data = Validator::make($this->normalizeVendorInput($data), $this->vendorRules($wedding))->validate();
            if (isset($data['custom_category_name'])) {
                $category = $this->createBudgetCategory->handle($user, $wedding, (string) $data['custom_category_name']);
            } else {
                $query = BudgetCategory::availableFor($wedding)->lockForUpdate();
                $category = isset($data['budget_category_id']) ? $query->find($data['budget_category_id'])
                    : $query->whereNull('wedding_id')->where('name', 'Venue')->first();
            }
            if ($category === null) {
                throw ValidationException::withMessages(['budget_category_id' => __('The selected category or global Venue is unavailable for this Wedding.')]);
            }
            $vendor = new WeddingVendor;
            $vendor->fill(Arr::only($data, $vendor->getFillable()));
            $vendor->wedding()->associate($wedding);
            $vendor->budgetCategory()->associate($category);
            if (! $vendor->save()) {
                throw new RuntimeException('Vendor could not be saved.');
            }

            return $vendor->refresh();
        });
    }
}
