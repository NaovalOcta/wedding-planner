<?php

namespace App\Actions\WeddingVendors;

use App\Actions\BudgetCategories\CreateBudgetCategory;
use App\Concerns\WeddingVendorValidationRules;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorFinancialSyncState;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Expense;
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

class UpdateWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(
        private CreateBudgetCategory $createBudgetCategory,
        private SyncVendorAgreementExpense $syncAgreement,
        private ResolveVendorObligation $resolutions,
    ) {}

    /** @param array<string, mixed> $data */
    public function handle(User $user, WeddingVendor $vendor, array $data): WeddingVendor
    {
        $persisted = WeddingVendor::query()->findOrFail($vendor->id);

        return DB::transaction(function () use ($user, $persisted, $data): WeddingVendor {
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
            Gate::forUser($user)->authorize('update', $wedding);
            $vendor = $wedding->weddingVendors()->lockForUpdate()->findOrFail($persisted->id);
            $data = Validator::make($this->normalizeVendorInput($data), $this->vendorRules($wedding, true))->validate();
            $canonical = Expense::query()->where('canonical_vendor_id', $vendor->id)->orderBy('id')->first();
            $this->validateFinancialUpdate($vendor, $canonical, $data);
            $termination = filter_var($data['terminate_obligation'] ?? false, FILTER_VALIDATE_BOOL)
                ? [
                    'fingerprint' => (string) ($data['obligation_fingerprint'] ?? ''),
                    'idempotency_key' => (string) ($data['idempotency_key'] ?? ''),
                ]
                : null;
            $category = null;
            if ($termination !== null) {
                if (array_key_exists('budget_category_id', $data) || array_key_exists('custom_category_name', $data)) {
                    throw ValidationException::withMessages([
                        'terminate_obligation' => __('Resolve the obligation without changing the Vendor category.'),
                    ]);
                }
                if (($data['booking_status'] ?? $vendor->booking_status->value) !== WeddingVendorBookingStatus::Cancelled->value) {
                    throw ValidationException::withMessages([
                        'terminate_obligation' => __('Only a cancelled Vendor obligation can be resolved.'),
                    ]);
                }
                if ($canonical !== null) {
                    Budget::query()->whereKey($canonical->budget_id)->lockForUpdate()->first();
                    $canonical = Expense::query()->whereKey($canonical->id)->lockForUpdate()->first();
                }
                $replayedResolution = $this->resolutions->replay(
                    $wedding,
                    $user,
                    ResolveVendorObligation::OPERATION_VENDOR_CANCEL,
                    $termination['idempotency_key'],
                    $termination['fingerprint'],
                );
                if ($replayedResolution !== null) {
                    if ((int) $replayedResolution->vendor_id_snapshot !== (int) $vendor->id
                        || $vendor->booking_status !== WeddingVendorBookingStatus::Cancelled
                        || ($canonical !== null && (int) $replayedResolution->expense_id_snapshot !== (int) $canonical->id)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => __('This confirmation does not belong to the current Vendor state. Reload and confirm again.'),
                        ]);
                    }

                    return $vendor->refresh();
                }
                if ($canonical === null) {
                    throw ValidationException::withMessages([
                        'terminate_obligation' => __('There is no retained obligation to resolve.'),
                    ]);
                }
                $this->resolutions->verify(
                    $wedding,
                    $user,
                    $canonical,
                    ResolveVendorObligation::OPERATION_VENDOR_CANCEL,
                    $termination['fingerprint'],
                    $vendor,
                );
                $category = $vendor->budgetCategory;
            }
            $previousAgreement = [
                'budget_id' => $vendor->budget_id,
                'agreed_price' => $vendor->agreed_price,
                'booking_status' => $vendor->booking_status,
            ];
            $category ??= isset($data['custom_category_name'])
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

            $this->syncAgreement->handle($wedding, $vendor, $previousAgreement);

            if ($termination !== null && $canonical !== null) {
                $canonical->refresh();
                $this->resolutions->persist(
                    $wedding,
                    $user,
                    $canonical,
                    ResolveVendorObligation::OPERATION_VENDOR_CANCEL,
                    $termination['fingerprint'],
                    $termination['idempotency_key'],
                    $vendor,
                );
            }

            return $vendor->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateFinancialUpdate(WeddingVendor $vendor, ?Expense $canonical, array $data): void
    {
        $hasFinancialChange = array_key_exists('budget_id', $data) || array_key_exists('agreed_price', $data);
        $requestedStatus = $data['booking_status'] ?? $vendor->booking_status->value;

        if ($vendor->booking_status === WeddingVendorBookingStatus::Cancelled && $hasFinancialChange) {
            throw ValidationException::withMessages([
                'agreed_price' => __('Reactivate this Vendor before changing its agreed price or Budget.'),
            ]);
        }

        if ($requestedStatus === WeddingVendorBookingStatus::Cancelled->value && $hasFinancialChange) {
            throw ValidationException::withMessages([
                'agreed_price' => __('Cancel the Vendor without changing its financial obligation.'),
            ]);
        }

        if ($hasFinancialChange && $vendor->financial_sync_state !== WeddingVendorFinancialSyncState::Enabled) {
            throw ValidationException::withMessages([
                'agreed_price' => __('This Vendor financial record requires review before it can be changed.'),
            ]);
        }

        if ($canonical !== null) {
            $nextPrice = $data['agreed_price'] ?? $vendor->agreed_price;
            $nextBudgetId = array_key_exists('budget_id', $data) ? $data['budget_id'] : $vendor->budget_id;

            if ($nextPrice === null || BigDecimal::of((string) $nextPrice)->isZero() || $nextBudgetId === null) {
                throw ValidationException::withMessages([
                    'agreed_price' => __('An existing Vendor obligation cannot be cleared through an ordinary edit.'),
                ]);
            }
        }

        $nextPrice = array_key_exists('agreed_price', $data) ? $data['agreed_price'] : $vendor->agreed_price;
        $nextBudgetId = array_key_exists('budget_id', $data) ? $data['budget_id'] : $vendor->budget_id;
        if ($nextPrice !== null && BigDecimal::of((string) $nextPrice)->isGreaterThan('0') && $nextBudgetId === null) {
            throw ValidationException::withMessages([
                'budget_id' => __('Select a Budget in this Wedding for a Vendor with an agreed price.'),
            ]);
        }
    }
}
