<?php

namespace App\Concerns;

use Closure;

trait FinancialValidationRules
{
    /** @return array<int, string|Closure> */
    protected function moneyRules(): array
    {
        return ['required', function (string $attribute, mixed $value, Closure $fail): void {
            if ((! is_int($value) && ! is_string($value))
                || preg_match('/^[0-9]+$/D', (string) $value) !== 1
                || strlen(ltrim((string) $value, '0')) > 15) {
                $fail(__('The :attribute must be a non-negative integer of at most 999999999999999.'));
            }
        }];
    }

    /** @return array<string, array<int, string>> */
    protected function obligationTerminationRules(): array
    {
        return [
            'terminate_obligation' => ['sometimes', 'boolean'],
            'obligation_fingerprint' => ['required_if_accepted:terminate_obligation', 'nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'idempotency_key' => ['required_if_accepted:terminate_obligation', 'nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ];
    }

    /** @return array<string, array<int, string>> */
    protected function financialAuthorityRules(): array
    {
        return array_fill_keys(['wedding_id', 'user_id', 'owner_id', 'member_id', 'role', 'currency',
            'budget_id', 'category_id', 'payment_status', 'category_scope_id',
            'is_system', 'is_predefined', 'type', 'vendor_id'], ['missing']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    protected function trimFinancialStrings(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = preg_replace('/^[\\s\\p{Z}]+|[\\s\\p{Z}]+$/u', '', $data[$key]);
            }
        }

        return $data;
    }
}
