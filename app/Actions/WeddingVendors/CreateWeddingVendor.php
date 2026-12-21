<?php

namespace App\Actions\WeddingVendors;

use App\Actions\BudgetCategories\CreateBudgetCategory;
use App\Concerns\WeddingVendorValidationRules;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\BudgetCategory;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(
        private CreateBudgetCategory $createBudgetCategory,
        private SyncVendorAgreementExpense $syncAgreement,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, Wedding $wedding, array $data): WeddingVendor
    {
        return DB::transaction(function () use ($user, $wedding, $data): WeddingVendor {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            Gate::forUser($user)->authorize('create', [WeddingVendor::class, $wedding]);
            $data = Validator::make($this->normalizeVendorInput($data), $this->vendorRules($wedding))->validate();
            $this->validateAgreementTarget($data);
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
            $vendor->financial_sync_state = WeddingVendorFinancialSyncState::Enabled;
            if (! $vendor->save()) {
                throw new RuntimeException('Vendor could not be saved.');
            }

            $this->syncAgreement->handle($wedding, $vendor);

            return $vendor->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    private function validateAgreementTarget(array $data): void
    {
        if (isset($data['agreed_price'])
            && BigDecimal::of((string) $data['agreed_price'])->isGreaterThan('0')
            && ! isset($data['budget_id'])) {
            throw ValidationException::withMessages([
                'budget_id' => __('Select a Budget in this Wedding for a Vendor with an agreed price.'),
            ]);
        }
    }
}
