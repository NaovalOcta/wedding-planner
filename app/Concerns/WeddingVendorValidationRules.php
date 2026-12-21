<?php

namespace App\Concerns;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Enums\WeddingVendorBookingStatus;
use App\Enums\WeddingVendorPriority;
use App\Models\Budget;
use App\Models\Wedding;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

trait WeddingVendorValidationRules
{
    use BudgetCategoryValidationRules;
    use FinancialValidationRules;

    /** @return array<string, mixed> */
    protected function vendorRules(Wedding $wedding, bool $updating = false): array
    {
        return [
            'vendor_name' => [...($updating ? ['sometimes'] : []), 'required', 'string', 'max:255'],
            'budget_category_id' => ['sometimes', 'required', 'integer', 'missing_with:custom_category_name',
                Rule::exists('budget_categories', 'id')->where(fn (Builder $query) => $query
                    ->where(fn (Builder $scope) => $scope->whereNull('wedding_id')->orWhere('wedding_id', $wedding->id)))],
            'custom_category_name' => ['sometimes', ...$this->categoryNameRules(), 'missing_with:budget_category_id'],
            'budget_id' => ['sometimes', 'nullable', 'string',
                function (string $attribute, mixed $value, Closure $fail) use ($wedding): void {
                    if ($value === null) {
                        return;
                    }

                    try {
                        (new ParseChecklistTaskIdentifier)->handle($value);
                    } catch (\InvalidArgumentException) {
                        $fail(__('The selected Budget is unavailable for this Wedding.'));

                        return;
                    }

                    if (! Budget::query()->where('wedding_id', $wedding->id)->whereKey($value)->exists()) {
                        $fail(__('The selected Budget is unavailable for this Wedding.'));
                    }
                }],
            'booking_status' => ['sometimes', 'required', Rule::enum(WeddingVendorBookingStatus::class)],
            'priority' => ['sometimes', 'required', Rule::enum(WeddingVendorPriority::class)],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'agreed_price' => ['sometimes', 'nullable', ...array_slice($this->moneyRules(), 1)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            ...array_diff_key($this->financialAuthorityRules(), ['budget_id' => true]),
            ...array_fill_keys(['financial_sync_state', 'canonical_vendor_id', 'source', 'payment_history_protected'], ['missing']),
            ...array_fill_keys(['vendor_category', 'marketplace_vendor_reference', 'deadline', 'wedding_vendor_id',
                'id', 'created_at', 'updated_at'], ['missing']),
            ...$this->obligationTerminationRules(),
        ];
    }

    /** @return array<string, mixed> */
    protected function vendorDeletionRules(bool $requireFingerprint = false): array
    {
        return [
            'confirmed' => ['required', 'boolean', 'accepted'],
            'deletion_fingerprint' => [$requireFingerprint ? 'required' : 'sometimes', 'string', 'regex:/^[a-f0-9]{64}$/'],
            ...$this->obligationTerminationRules(),
            ...$this->financialAuthorityRules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function vendorBulkDeletionRules(array $input, bool $requireFingerprints = false): array
    {
        $rules = [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'ids.*' => ['bail', 'required', 'string', 'distinct:strict', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    (new ParseChecklistTaskIdentifier)->handle($value);
                } catch (\InvalidArgumentException) {
                    $fail(__('The selected Vendor identifier is invalid.'));
                }
            }],
            'confirmed' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== true) {
                    $fail(__('Explicit confirmation is required.'));
                }
            }],
            'deletion_fingerprints' => [$requireFingerprints ? 'required' : 'sometimes', 'array', 'min:1', 'max:50'],
            'deletion_fingerprints.*' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ];

        return [...$rules, ...array_fill_keys(array_diff(array_keys($input), [...array_keys($rules), 'expected_cycle']), ['missing'])];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function normalizeVendorInput(array $data): array
    {
        $data = $this->trimFinancialStrings($data, ['vendor_name', 'custom_category_name', 'contact_person', 'phone_number', 'email', 'notes']);
        foreach (['contact_person', 'phone_number', 'email', 'notes'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] === '') {
                $data[$key] = null;
            }
        }

        return $data;
    }
}
